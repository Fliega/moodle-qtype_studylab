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

use qtype_studylab\local\review;
use qtype_studylab\local\study_desk;
use qtype_studylab\local\view;

/**
 * Shows study design questions, what students did, and the truth.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_studylab_renderer extends qtype_renderer {
    /** @var string[] Texts the workspace needs besides those of the question. */
    private const TEXTS = [
        'back', 'busy', 'choicenumber', 'chooseone', 'coins', 'coinsleft', 'coinsmissing', 'compare', 'conclude', 'done',
        'donetext', 'download', 'failed', 'free', 'grouptable', 'invented', 'keepequal', 'lookintro', 'lookintrobinary',
        'looktitle', 'mattersaxis', 'newstudy', 'next', 'nothingrecorded', 'pickvariable', 'planready', 'runbutton', 'runintro',
        'runtitle', 'saved', 'start', 'startintro', 'step:conclude', 'step:look', 'step:plan', 'step:question', 'step:run', 'steps',
        'technicalterm', 'terms', 'toomuch', 'variablesnone', 'whatmeans', 'yourresult', 'yourstudy', 'announce', 'announcehelp',
        'questionnumber', 'severalpossible', 'impossible', 'errorserver', 'errorsession',
    ];

    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_studylab_question $question */
        $question = $qa->get_question();
        $text = html_writer::div($question->format_questiontext($qa), 'qtext');
        $response = ['answer' => $qa->get_last_qt_var('answer')];
        if ($options->readonly) {
            $looks = study_desk::analyses($qa, $question->count_studies());
            $data = (new review($question))->answer($response, $looks, (bool)$options->correctness);
            return $text . $this->render_from_template('qtype_studylab/review', $data);
        }
        study_desk::open($qa);
        $id = $qa->get_outer_question_div_unique_id() . '-studylab';
        $this->page->requires->js_call_amd('qtype_studylab/workspace', 'init', [$id]);
        return $text . $this->render_from_template('qtype_studylab/workspace', [
            'uniqid' => $id,
            'inputname' => $qa->get_qt_field_name('answer'),
            'answer' => (string)$response['answer'],
            'config' => json_encode($this->config($qa, $response)),
            'error' => $qa->get_state() === question_state::$invalid ? $question->get_validation_error($response) : '',
        ]);
    }

    /**
     * What the workspace needs.
     *
     * @param question_attempt $qa Attempt.
     * @param array $response Last response.
     * @return array
     */
    private function config(question_attempt $qa, array $response): array {
        /** @var qtype_studylab_question $question */
        $question = $qa->get_question();
        $view = new view($question->get_definition());
        $answer = $question->get_answer($response);
        $study = $question->current_study();
        $looks = count(study_desk::analyses($qa, $question->count_studies()));
        $texts = [];
        foreach (self::TEXTS as $name) {
            $texts[$name] = $view->say('ui:' . $name, ['number' => '{number}', 'total' => '{total}', 'reason' => '{reason}']);
        }
        return $view->task() + [
            'usageid' => $qa->get_usage_id(),
            'slot' => $qa->get_slot(),
            'planfirst' => (bool)$question->planfirst,
            'runsleft' => $question->runs - $question->count_studies(),
            'studies' => $question->count_studies(),
            // An empty list and an empty object look the same in PHP, but not in the browser.
            // It includes choices that are not finished; the comparison below needs a finished one.
            'answer' => (object)$question->get_entered($response),
            'study' => $study ? $view->study($study, (bool)$question->allowdownload) : null,
            'analysis' => isset($answer['analysis']) ? $view->analysis($study, $answer['analysis'], $looks) : null,
            'relevantvalue' => $question->get_definition()['outcome']['relevant'],
            'ui' => $texts,
        ];
    }

    #[\Override]
    public function correct_response(question_attempt $qa) {
        /** @var qtype_studylab_question $question */
        $question = $qa->get_question();
        if (!$question->showtruth) {
            return '';
        }
        $truth = (new review($question))->truth(['answer' => $qa->get_last_qt_var('answer')]);
        return $this->render_from_template('qtype_studylab/truth', $truth);
    }
}
