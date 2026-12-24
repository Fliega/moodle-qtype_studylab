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

use qtype_studylab\local\template_library;

/**
 * Test questions of the study design question type.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_studylab_test_helper extends question_test_helper {
    /** @var array Answer with a good plan for the blood pressure question. */
    public const PLAN = [
        'plan' => ['structure' => 'random', 'comparison' => 'placebo', 'blinding' => 'both', 'sampling' => 'randomsample',
            'measured' => ['severity'], 'participants' => 125],
    ];

    #[\Override]
    public function get_test_questions() {
        return ['bloodpressure', 'smoking', 'webpage', 'announced'];
    }

    /**
     * Form data of a question made from a template.
     *
     * @param string $template Name of the template.
     * @param array $more Other settings.
     * @return stdClass
     */
    private static function form_data(string $template, array $more = []): stdClass {
        return (object)($more + [
            'name' => 'Study ' . $template,
            'questiontext' => ['text' => 'Plan a study.', 'format' => FORMAT_HTML],
            'generalfeedback' => ['text' => 'Chance makes groups alike.', 'format' => FORMAT_HTML],
            'defaultmark' => 1,
            'penalty' => 0.3333333,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'definition' => template_library::json($template),
            'runs' => 1,
            'planfirst' => 0,
            'allowdownload' => 0,
            'showtruth' => 1,
            'hint' => [['text' => 'Look at both ends of the interval.', 'format' => FORMAT_HTML]],
        ]);
    }

    /**
     * Form data of the blood pressure question.
     *
     * @return stdClass
     */
    public function get_studylab_question_form_data_bloodpressure(): stdClass {
        return self::form_data('bloodpressure');
    }

    /**
     * Form data of a question in which nothing can be assigned.
     *
     * @return stdClass
     */
    public function get_studylab_question_form_data_smoking(): stdClass {
        return self::form_data('smoking', ['runs' => 2, 'allowdownload' => 1]);
    }

    /**
     * Form data of a question with percentages.
     *
     * @return stdClass
     */
    public function get_studylab_question_form_data_webpage(): stdClass {
        return self::form_data('webpage');
    }

    /**
     * Form data of a question in which the comparison is announced.
     *
     * @return stdClass
     */
    public function get_studylab_question_form_data_announced(): stdClass {
        return self::form_data('bloodpressure', ['planfirst' => 1, 'allowdownload' => 1, 'runs' => 2]);
    }
}
