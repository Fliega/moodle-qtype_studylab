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

use qtype_studylab\local\definition_check;
use qtype_studylab\local\grader;
use qtype_studylab\local\study_desk;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/lib.php');

/**
 * Loads, saves, imports and exports study design questions.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_studylab extends question_type {
    /** @var array<string, string|int|null> Columns of the options table with the values used when one is missing. */
    public const OPTION_FIELDS = [
        'definition' => '',
        'weights' => null,
        'runs' => 1,
        'planfirst' => 0,
        'allowdownload' => 0,
        'showtruth' => 1,
    ];

    /** @var string[] Settings of which the last choice is used for new questions. */
    public const REMEMBERED = ['runs', 'planfirst', 'allowdownload', 'showtruth'];

    #[\Override]
    public function extra_question_fields() {
        return ['qtype_studylab_options', ...array_keys(self::OPTION_FIELDS)];
    }

    #[\Override]
    public function save_defaults_for_new_questions(stdClass $fromform): void {
        parent::save_defaults_for_new_questions($fromform);
        foreach (self::REMEMBERED as $field) {
            if (isset($fromform->$field)) {
                $this->set_default_value($field, (string)(int)$fromform->$field);
            }
        }
    }

    /**
     * Give settings their type and range.
     *
     * @param object $question Settings from the form, an import or a backup.
     */
    public static function clean_settings(object $question): void {
        $weights = $question->weights ?? null;
        $question->weights = json_encode(grader::weights(is_array($weights) ? json_encode($weights) : $weights));
        $question->runs = max(1, min(study_desk::MAX_RUNS, (int)($question->runs ?? 1)));
        foreach (['planfirst', 'allowdownload'] as $field) {
            $question->$field = empty($question->$field) ? 0 : 1;
        }
        $question->showtruth = (int)(bool)($question->showtruth ?? 1);
    }

    #[\Override]
    public function save_question_options($question) {
        // Imports and web services get here without the checks of the form.
        $problems = definition_check::problems($question->definition ?? null);
        if ($problems) {
            return (object)['error' => implode(' ', $problems)];
        }
        self::clean_settings($question);
        parent::save_question_options($question);
        $this->save_hints($question);
        return true;
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        foreach (['runs', 'planfirst', 'allowdownload', 'showtruth'] as $field) {
            $question->$field = (int)$question->$field;
        }
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        return null;
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        $weights = grader::weights($questiondata->options->weights ?? null);
        $parts = [];
        foreach ($weights as $name => $weight) {
            $share = $weight / array_sum($weights);
            $parts[$name] = [
                'right' => new question_possible_response(get_string('outcome:right', 'qtype_studylab'), $share),
                'partly' => new question_possible_response(get_string('outcome:partly', 'qtype_studylab'), $share / 2),
                'wrong' => new question_possible_response(get_string('outcome:wrong', 'qtype_studylab'), 0),
                null => question_possible_response::no_response(),
            ];
        }
        return $parts;
    }

    #[\Override]
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (($data['@']['type'] ?? '') !== $this->name()) {
            return false;
        }
        $question = $format->import_headers($data);
        $question->qtype = $this->name();
        foreach (self::OPTION_FIELDS as $field => $default) {
            $value = $format->getpath($data, ['#', $field, 0, '#'], $default);
            // In a file that was edited by hand, elements inside of a setting arrive as a list.
            $question->$field = is_array($value) ? $default : $value;
        }
        $format->import_hints($question, $data);
        return $question;
    }
}
