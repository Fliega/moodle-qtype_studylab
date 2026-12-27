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

declare(strict_types=1);

namespace qtype_studylab\local;

use qtype_studylab\local\stats\result;

/**
 * Data for the review: what a student did, how it was marked, and the truth behind the data.
 *
 * What is shown when follows the review options of the activity; the renderer decides that.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review {
    /** @var int Points of the curve. */
    private const CURVE = 60;

    /** @var array Definition. */
    private array $definition;

    /** @var view Texts. */
    private view $view;

    /**
     * Create a review.
     *
     * @param \qtype_studylab_question $question Question with the state of the attempt.
     */
    public function __construct(
        /** @var \qtype_studylab_question Question with the state of the attempt. */
        private readonly \qtype_studylab_question $question
    ) {
        $this->definition = $question->get_definition();
        $this->view = new view($this->definition);
    }

    /**
     * What a student did.
     *
     * @param array $response Response.
     * @param array[] $looks Comparisons the student looked at.
     * @param bool $marks Whether to tell what was right.
     * @return array Data for the template.
     */
    public function answer(array $response, array $looks, bool $marks): array {
        $answer = $this->question->get_answer($response);
        $study = $this->question->current_study();
        $plan = $study?->plan ?? $answer['plan'];
        $result = $study?->analyse($answer['analysis'] ?? null);
        $given = ['fair' => $this->view->sentence($plan)];
        if (isset($answer['analysis'])) {
            $given['analysis'] = $this->view->analysis_name($answer['analysis']);
        }
        if ($result && isset($answer['reading'])) {
            $name = view::reading_order($study->seed)[strpos('abcd', $answer['reading'])];
            $given['reading'] = $this->view->reading_text($name, $result);
        }
        foreach (['evidence', 'cause', 'reach'] as $name) {
            if (isset($answer[$name])) {
                $given[$name] = $this->view->say($name . ':' . $answer[$name]);
            }
        }
        if (isset($answer['weak'])) {
            $given['weak'] = implode('; ', array_map(fn(string $id): string => $this->view->say("weak:$id"), $answer['weak']));
        }
        $fractions = $marks ? $this->question->grade_parts($response) : [];
        $rows = [];
        foreach (array_keys(grader::WEIGHTS) as $name) {
            $outcome = $marks ? \qtype_studylab_question::outcome($fractions[$name]) : null;
            $rows[] = [
                'name' => get_string('part:' . $name, 'qtype_studylab'),
                'given' => $given[$name] ?? ($name === 'people' ? (string)($plan['participants'] ?? '') : ''),
                'outcome' => $outcome,
                'outcometext' => $outcome === null ? null : get_string('outcome:' . $outcome, 'qtype_studylab'),
            ];
        }
        $data = [
            'question' => $this->definition['story']['question'],
            'wasrun' => $study !== null,
            'rows' => $rows,
            'marked' => $marks,
            'result' => $result ? $this->view->analysis($study, $answer['analysis'], count($looks)) : null,
            'looks' => array_map(fn(array $look): string => $this->view->analysis_name($look), $looks),
            'severallooks' => count($looks) > 1,
        ];
        if ($study) {
            $data['groups'] = array_column($this->view->study($study, false)['groups'], null);
        }
        $announced = $this->question->get_announced();
        $data['announced'] = $announced ? $this->view->analysis_name($announced) : null;
        return $data;
    }

    /**
     * The truth: the real effect, what else moved the numbers, and the best plan.
     *
     * @param array $response Response.
     * @return array Data for the template.
     */
    public function truth(array $response): array {
        $reference = study::reference($this->definition);
        $grader = $this->question->grader();
        $best = $grader->best_plan();
        $data = [
            'effect' => $this->view->say('truth:effect', ['effect' => $this->view->number($reference['truth'])]),
            'causes' => $this->causes(),
            'best' => $this->view->sentence($best['plan']),
            'bestanalysis' => $this->view->analysis_name($best['analysis']),
        ];
        $study = $this->question->current_study();
        $analysis = $this->question->get_answer($response)['analysis'] ?? null;
        $result = $study?->analyse($analysis);
        if ($result) {
            $data['weaknesses'] = array_map(
                fn(string $name): string => $this->view->say('weak:' . $name),
                $grader->weaknesses($study->plan)[0]
            );
            $data['fits'] = [
                $this->view->say('evidence:' . $grader->right_evidence($result)[0]),
                $this->view->say('cause:' . $grader->right_cause($study->plan, $result)[0]),
                $this->view->say('reach:' . $grader->right_reach($study->plan)),
            ];
            $measured = implode(',', array_values(array_intersect(plan::measurable($this->definition), $analysis['adjust'])));
            [$bias, $error] = $reference['plans'][plan::key($study->plan)][$measured];
            $error /= sqrt($study->plan['participants']);
            $data['average'] = $this->view->say('truth:average', [
                'average' => $this->view->number($reference['truth'] + $bias),
                'effect' => $this->view->number($reference['truth']),
                'own' => $this->view->number($result->difference),
            ]);
            $data['curve'] = $this->curve($reference['truth'], $bias, $error, $result);
        }
        return $data;
    }

    /**
     * Sentences about variables that mislead.
     *
     * @return string[]
     */
    private function causes(): array {
        $sentences = [];
        $outcome = $this->definition['outcome'];
        foreach ($this->definition['variables'] as $variable) {
            $id = $variable['id'];
            if ($variable['moved']) {
                $sentences[] = $this->view->say('truth:moved', ['name' => $variable['name']]);
            } else if (isset($this->definition['choosing']['causes'][$id]) && isset($outcome['causes'][$id])) {
                $sentences[] = $this->view->say('truth:confounder', ['name' => $variable['name']]);
            }
            if (isset($this->definition['volunteering']['causes'][$id]) && isset($outcome['depends'][$id])) {
                $sentences[] = $this->view->say('truth:volunteers', ['name' => $variable['name']]);
            }
        }
        foreach (['expectation', 'observer', 'trend'] as $name) {
            if ($this->definition['distortion'][$name]) {
                $sentences[] = $this->view->say('truth:' . $name);
            }
        }
        return $sentences;
    }

    /**
     * Where the results of many repeated studies would lie.
     *
     * @param float $truth True effect.
     * @param float $bias Average error.
     * @param float $error Standard error.
     * @param result $result Result of the student.
     * @return array Positions for a drawing of 600 by 150, and on which side of its position each label is written.
     */
    private function curve(float $truth, float $bias, float $error, result $result): array {
        $centre = $truth + $bias;
        $low = min($centre - 3.5 * $error, $truth, $result->difference, 0.0);
        $high = max($centre + 3.5 * $error, $truth, $result->difference, 0.0);
        $x = static fn(float $value): float => round(30 + 540 * ($value - $low) / ($high - $low), 1);
        $points = [];
        for ($i = 0; $i <= self::CURVE; $i++) {
            $z = -3.5 + 7 * $i / self::CURVE;
            $points[] = $x($centre + $z * $error) . ',' . round(110 - 85 * exp(-$z * $z / 2), 1);
        }
        // A label near an edge goes towards the middle, so it is not cut off.
        $side = static fn(float $position): string => $position < 120 ? 'start' : ($position > 480 ? 'end' : 'middle');
        return [
            'points' => implode(' ', $points),
            'truth' => $x($truth),
            'own' => $x($result->difference),
            'zero' => $x(0.0),
            'truthside' => $side($x($truth)),
            'ownside' => $side($x($result->difference)),
            'zeroside' => $side($x(0.0)),
        ];
    }
}
