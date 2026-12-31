<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

use qtype_studylab\local\analysis;
use qtype_studylab\local\definition;
use qtype_studylab\local\grader;
use qtype_studylab\local\plan;
use qtype_studylab\local\study;
use qtype_studylab\local\study_desk;
use qtype_studylab\local\view;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/questionbase.php');

/**
 * A study design question in use.
 *
 * The response is one variable, answer: a JSON object written by the browser. It is cleaned whenever it is read. The first
 * step of an attempt stores the seed and the studies the student ran; data are made again from them when needed.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_studylab_question extends question_graded_automatically {
    /** @var int Longest response in bytes. */
    private const MAX_ANSWER = 8192;

    /** @var string[] Parts of a conclusion that are one choice. */
    private const CONCLUSION = ['evidence' => grader::EVIDENCE, 'cause' => grader::CAUSE, 'reach' => grader::REACH];

    /** @var string JSON definition with the hidden model. */
    public string $definition = '{}';

    /** @var string|null JSON with the weights of the parts. */
    public ?string $weights = null;

    /** @var int How many studies a student may run. */
    public int $runs = 1;

    /** @var int Whether the comparison is announced before the run. */
    public int $planfirst = 0;

    /** @var int Whether students can download their data. */
    public int $allowdownload = 0;

    /** @var int Whether the review shows the hidden model. */
    public int $showtruth = 1;

    /** @var string Seed of the attempt. */
    protected string $seed = '';

    /** @var array[] Studies of this attempt as recorded by the server. */
    protected array $studies = [];

    /** @var array|null Decoded definition. */
    private ?array $decoded = null;

    /** @var study[] Studies with their data, by run. */
    private array $cachedstudies = [];

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $this->seed = bin2hex(random_bytes(8));
        $this->studies = [];
        $this->cachedstudies = [];
        $step->set_qt_var('_seed', $this->seed);
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $this->seed = (string)$step->get_qt_var('_seed');
        $this->studies = study_desk::runs($step);
        $this->cachedstudies = [];
    }

    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $message = parent::validate_can_regrade_with_other_version($otherversion);
        if ($message !== null) {
            return $message;
        }
        // Texts and weights may change, but not what decides about the data of the student.
        $sametask = definition::model($this->get_definition()) == definition::model($otherversion->get_definition());
        return $sametask ? null : get_string('regradetaskchanged', 'qtype_studylab');
    }

    #[\Override]
    public function get_expected_data() {
        return ['answer' => PARAM_RAW];
    }

    #[\Override]
    public function get_correct_response() {
        // A response cannot run a study, so this alone earns only the marks for the plan.
        $best = $this->grader()->best_plan();
        return ['answer' => json_encode(['plan' => $best['plan'], 'announced' => $best['analysis']])];
    }

    #[\Override]
    public function get_right_answer_summary() {
        $best = $this->grader()->best_plan();
        $view = new view($this->get_definition());
        return $view->sentence($best['plan']) . ' ' . $view->analysis_name($best['analysis']);
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        return $this->graded_plan($this->get_answer($response)) !== null;
    }

    #[\Override]
    public function is_complete_response(array $response) {
        return $this->missing($this->get_answer($response)) === null;
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        // If this is true, Moodle stores nothing. Half a choice has to count as a difference, else it is gone on the next page.
        return $this->get_entered($prevresponse) === $this->get_entered($newresponse);
    }

    #[\Override]
    public function get_validation_error(array $response) {
        $missing = $this->missing($this->get_answer($response));
        return $missing === null ? '' : get_string('missing:' . $missing, 'qtype_studylab');
    }

    #[\Override]
    public function summarise_response(array $response) {
        $answer = $this->get_answer($response);
        $view = new view($this->get_definition());
        $plan = $this->current_study()?->plan ?? $answer['plan'];
        $parts = array_filter([
            $view->sentence($plan),
            isset($answer['analysis']) ? $view->analysis_name($answer['analysis']) : '',
            isset($answer['reading']) ? $answer['reading'] : '',
        ]);
        foreach (array_keys(self::CONCLUSION) as $name) {
            $parts[] = isset($answer[$name]) ? $view->say($name . ':' . $answer[$name]) : '';
        }
        foreach ($answer['weak'] ?? [] as $weakness) {
            $parts[] = $view->say('weak:' . $weakness);
        }
        return implode('; ', array_filter($parts)) ?: null;
    }

    #[\Override]
    public function grade_response(array $response) {
        $weights = $this->get_weights();
        $fraction = 0.0;
        foreach ($this->grade_parts($response) as $name => $mark) {
            $fraction += $mark * $weights[$name] / array_sum($weights);
        }
        $fraction = round($fraction, 7);
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function classify_response(array $response) {
        $answer = $this->get_answer($response);
        $weights = $this->get_weights();
        $marks = $this->grade_parts($response);
        $view = new view($this->get_definition());
        $given = [
            'fair' => plan::key($this->graded_plan($answer) ?? []),
            'people' => (string)($this->graded_plan($answer)['participants'] ?? ''),
            'analysis' => isset($answer['analysis']) ? $view->analysis_name($answer['analysis']) : '',
            'reading' => $answer['reading'] ?? '',
            'weak' => implode(', ', array_map(static fn(string $id): string => $view->say("weak:$id"), $answer['weak'] ?? [])),
        ];
        foreach (array_keys(self::CONCLUSION) as $name) {
            $given[$name] = isset($answer[$name]) ? $view->say($name . ':' . $answer[$name]) : '';
        }
        $classified = [];
        foreach ($marks as $name => $mark) {
            $classified[$name] = $given[$name] === '' ? question_classified_response::no_response()
                : new question_classified_response(
                    self::outcome($mark),
                    $given[$name],
                    $mark * $weights[$name] / array_sum($weights)
                );
        }
        return $classified;
    }

    /**
     * What a mark means.
     *
     * @param float $mark Fraction.
     * @return string right, partly or wrong.
     */
    public static function outcome(float $mark): string {
        return $mark > 0.99 ? 'right' : ($mark > 0.01 ? 'partly' : 'wrong');
    }

    #[\Override]
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if ($component === 'question' && $filearea === 'hint') {
            return $this->check_hint_file_access($qa, $options, $args);
        }
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }

    #[\Override]
    public function get_question_definition_for_external_rendering(question_attempt $qa, question_display_options $options) {
        // The mobile app cannot run studies, and the definition holds the hidden model.
        return null;
    }

    /**
     * The definition. It contains the hidden model.
     *
     * @return array
     */
    public function get_definition(): array {
        return $this->decoded ??= definition::decode($this->definition)
            ?? throw new coding_exception('The definition of the question is broken.');
    }

    /**
     * Weights of the parts.
     *
     * @return int[]
     */
    public function get_weights(): array {
        return grader::weights($this->weights);
    }

    /**
     * Marks studies of this question.
     *
     * @return grader
     */
    public function grader(): grader {
        return new grader($this->get_definition(), study::reference($this->get_definition()));
    }

    /**
     * A study of this attempt.
     *
     * @param array $plan Complete plan.
     * @param int $number Number of the run.
     * @return study
     */
    public function study(array $plan, int $number): study {
        return $this->cachedstudies[$number] ??= new study($this->get_definition(), $plan, $this->seed . '|' . $number);
    }

    /**
     * The latest study of this attempt.
     *
     * @return study|null Null if none was run.
     */
    public function current_study(): ?study {
        $number = count($this->studies);
        return $number ? $this->study($this->studies[$number]['plan'], $number) : null;
    }

    /**
     * Number of studies run in this attempt.
     *
     * @return int
     */
    public function count_studies(): int {
        return count($this->studies);
    }

    /**
     * The comparison that was announced for the latest study.
     *
     * @return array|null
     */
    public function get_announced(): ?array {
        return $this->studies[count($this->studies)]['announced'] ?? null;
    }

    /**
     * Everything a student has entered, also what cannot be marked yet. For storing and for showing the page again.
     *
     * @param array $response Response.
     * @return array As get_answer(), but a comparison may lack the variables to keep equal.
     */
    public function get_entered(array $response): array {
        return $this->clean_entered($response['answer'] ?? null);
    }

    /**
     * The part of a response that can be run and marked.
     *
     * @param array $response Response.
     * @return array With plan, and whatever else the student has chosen.
     */
    public function get_answer(array $response): array {
        return $this->clean_answer($response['answer'] ?? null);
    }

    /**
     * Clean an answer and leave out comparisons that lack something.
     *
     * @param string|null $json JSON from the browser.
     * @return array
     */
    public function clean_answer(?string $json): array {
        $answer = $this->clean_entered($json);
        if (isset($answer['announced']) && !analysis::is_ready($answer['announced'])) {
            unset($answer['announced']);
        }
        if (isset($answer['analysis']) && !analysis::is_ready($answer['analysis'])) {
            // A conclusion is about the result of a comparison, and there is none.
            $answer = array_diff_key($answer, ['analysis' => 1, 'reading' => 1, 'weak' => 1], self::CONCLUSION);
        }
        return $answer;
    }

    /**
     * Clean what a student has entered.
     *
     * @param string|null $json JSON from the browser.
     * @return array
     */
    private function clean_entered(?string $json): array {
        $raw = strlen((string)$json) > self::MAX_ANSWER ? [] : json_decode((string)$json, true, 5);
        $raw = is_array($raw) ? $raw : [];
        $part = static fn(string $name): array => is_array($raw[$name] ?? null) ? $raw[$name] : [];
        $definition = $this->get_definition();
        $answer = ['plan' => plan::clean($definition, $part('plan'))];
        $study = $this->current_study();
        if ($this->planfirst && isset($answer['plan']['structure'])) {
            $answer['announced'] = analysis::choice($answer['plan'], $part('announced'));
        }
        // A conclusion needs a study, and one about an earlier study says nothing about the data of the latest.
        $isabout = $study && (int)($raw['study'] ?? count($this->studies)) === count($this->studies);
        $answer['analysis'] = $isabout ? analysis::choice($study->plan, $part('analysis')) : null;
        if ($answer['analysis'] !== null) {
            $answer['reading'] = in_array($raw['reading'] ?? null, ['a', 'b', 'c', 'd'], true) ? $raw['reading'] : null;
            foreach (self::CONCLUSION as $name => $values) {
                $answer[$name] = in_array($raw[$name] ?? null, $values, true) ? $raw[$name] : null;
            }
            $weak = array_values(array_intersect([...grader::WEAK, 'none'], array_filter($part('weak'), 'is_string')));
            $answer['weak'] = in_array('none', $weak, true) ? ['none'] : $weak;
        }
        return array_filter($answer, static fn(mixed $value, string $name): bool => $name === 'plan'
            || ($value !== null && $value !== []), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The first thing that is missing.
     *
     * @param array $answer Clean answer.
     * @return string|null Null if the answer is complete.
     */
    private function missing(array $answer): ?string {
        if (!$this->studies) {
            return plan::missing($this->get_definition(), $answer['plan']) === null ? 'run' : 'plan';
        }
        foreach (['analysis', 'reading', 'evidence', 'cause', 'reach', 'weak'] as $name) {
            if (!isset($answer[$name])) {
                return $name === 'analysis' ? 'analysis' : 'conclusion';
            }
        }
        return null;
    }

    /**
     * The plan that is marked: the one of the study, or else the one the student meant to run.
     *
     * @param array $answer Clean answer.
     * @return array|null Null if there is no plan that could be run.
     */
    public function graded_plan(array $answer): ?array {
        $study = $this->current_study();
        if ($study) {
            return $study->plan;
        }
        $definition = $this->get_definition();
        $isready = plan::missing($definition, $answer['plan']) === null
            && plan::cost($definition, $answer['plan']) <= $definition['budget'];
        return $isready ? $answer['plan'] : null;
    }

    /**
     * Marks for the parts of a response.
     *
     * @param array $response Response.
     * @return array<string, float> Fractions by part.
     */
    public function grade_parts(array $response): array {
        $answer = $this->get_answer($response);
        $plan = $this->graded_plan($answer);
        if ($plan === null) {
            return array_fill_keys(array_keys(grader::WEIGHTS), 0.0);
        }
        $study = $this->current_study();
        if (isset($answer['reading'])) {
            $answer['reading'] = view::reading_order($study->seed)[strpos('abcd', $answer['reading'])];
        }
        $marks = $this->grader()->grade($plan, $answer, $study?->analyse($answer['analysis'] ?? null));
        $announced = $this->get_announced();
        if ($announced !== null && $this->planfirst && isset($answer['analysis']) && $answer['analysis'] !== $announced) {
            // Another comparison than the announced one is allowed, but it counts half. Nothing was announced in attempts
            // that began before the teacher switched this on.
            $marks['analysis'] /= 2;
        }
        return $marks;
    }
}
