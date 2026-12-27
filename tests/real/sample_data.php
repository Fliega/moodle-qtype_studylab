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

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_studylab\local\definition;
use qtype_studylab\local\grader;
use qtype_studylab\local\plan;
use qtype_studylab\local\study_desk;
use qtype_studylab\local\template_library;
use qtype_studylab\local\view;

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_studylab_sample_data {
    /**
     * Form data of the questions: one for each template, the first four with other settings or texts.
     *
     * @return stdClass[]
     */
    public function forms(): array {
        $names = array_merge(...array_values(array_map('array_keys', template_library::menu())));
        sort($names);
        $forms = [];
        foreach ($names as $number => $name) {
            $definition = definition::decode(template_library::json($name));
            $form = (object)[
                'name' => $definition['title'],
                'questiontext' => ['text' => template_library::questiontext($definition), 'format' => FORMAT_HTML],
                'generalfeedback' => ['text' => 'Chance makes groups alike.', 'format' => FORMAT_HTML],
                'defaultmark' => 1,
                'penalty' => 0.3333333,
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
                'definition' => definition::encode($definition),
                'weights' => grader::WEIGHTS,
                'runs' => 1 + $number % 3,
                'planfirst' => $number % 2,
                'allowdownload' => $number % 2,
                'showtruth' => 1,
                'hint' => [['text' => 'Look at both ends of the interval.', 'format' => FORMAT_HTML]],
            ];
            if ($number === 1) {
                $form->weights = ['fair' => 50, 'people' => 50] + array_fill_keys(array_keys(grader::WEIGHTS), 0);
            }
            if ($number === 2) {
                // Signs that are easily escaped twice or cut.
                $definition['story']['question'] = 'Does "A & B" help people with p<0.05, <b>n<30</b>, 李?';
                $definition['story']['treated'] = 'Group <A> & more';
                $definition['outcome']['name'] = 'Score <5 & "up"';
                $form->name = 'Signs A & B: 李';
                $form->definition = definition::encode($definition);
            }
            $forms[] = $form;
        }
        return $forms;
    }

    /**
     * Lets the current user work on a question and returns the answer.
     *
     * Of ten students, one gives up after the plan, one gives no answer, four follow the best plan and four a random one.
     *
     * @param question_attempt $qa Attempt.
     * @param int $number Number of the student.
     * @return string[]
     */
    public function answer(question_attempt $qa, int $number): array {
        /** @var qtype_studylab_question $question */
        $question = $qa->get_question();
        $kind = ($number * 7 + $qa->get_slot() * 3) % 10;
        if ($kind === 0) {
            return [];
        }
        $best = $question->grader()->best_plan();
        [$plan, $analysis] = [$best['plan'], $best['analysis']];
        if ($kind > 5) {
            $definition = $question->get_definition();
            $plans = plan::all($definition);
            $plan = $plans[array_rand($plans)];
            $plan['measured'] = plan::groups($plan) === 2 ? array_slice(plan::measurable($definition), 0, 1) : [];
            $plan['participants'] = $definition['participants']['min'];
            $analysis = ['kind' => plan::groups($plan) === 1 ? 'strangers' : 'groups', 'adjust' => []];
            if (plan::cost($definition, $plan) > $definition['budget']) {
                $plan['measured'] = [];
            }
        }
        $answer = ['plan' => $plan, 'announced' => $analysis];
        if ($kind === 1) {
            return ['answer' => json_encode($answer)];
        }
        study_desk::open($qa);
        try {
            study_desk::run($qa->get_usage_id(), $qa->get_slot(), $answer);
            study_desk::analyse($qa->get_usage_id(), $qa->get_slot(), $analysis);
        } catch (moodle_exception $e) {
            // The random plan costs too much: the student stops here.
            return ['answer' => json_encode($answer)];
        }
        $qa = question_engine::load_questions_usage_by_activity($qa->get_usage_id())->get_question_attempt($qa->get_slot());
        $question = $qa->get_question();
        $study = $question->current_study();
        $result = $study->analyse($analysis);
        $conclusion = [
            'reading' => 'abcd'[array_search('right', view::reading_order($study->seed), true)],
            'evidence' => $result ? $question->grader()->right_evidence($result)[0] : 'cannottell',
            'cause' => $result ? $question->grader()->right_cause($study->plan, $result)[0] : 'none',
            'reach' => $question->grader()->right_reach($study->plan),
            'weak' => $question->grader()->weaknesses($study->plan)[0] ?: ['none'],
        ];
        if ($kind > 5) {
            $conclusion = ['reading' => 'abcd'[$number % 4], 'evidence' => grader::EVIDENCE[$number % 5],
                'cause' => grader::CAUSE[$number % 3], 'reach' => grader::REACH[$number % 2], 'weak' => ['none']];
        }
        return ['answer' => json_encode($answer + ['analysis' => $analysis] + $conclusion)];
    }
}
