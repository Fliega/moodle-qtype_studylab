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
use qtype_studylab\local\template_library;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/moodle2/restore_qtype_extrafields_plugin.class.php');
require_once($CFG->dirroot . '/question/type/studylab/questiontype.php');

/**
 * Restores the settings of study design questions. Responses contain no ids, so they need no recoding.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_studylab_plugin extends restore_qtype_extrafields_plugin {
    /**
     * Restore the settings of a question.
     *
     * A backup is a file that anybody can edit, so the settings get the same checks as in the form.
     *
     * @param array $data Data from the backup.
     */
    public function process_studylab($data): void {
        $data = (object)$data;
        $problems = definition_check::problems($data->definition ?? null);
        if ($problems) {
            // Without a task the question cannot be opened, not even to correct it.
            $data->definition = template_library::json(template_library::DEFAULT);
            $message = 'Study design question ' . $this->get_new_parentid('question') . ': the study was replaced. '
                . implode(' ', $problems);
            $this->task->log($message, backup::LOG_WARNING);
        }
        qtype_studylab::clean_settings($data);
        $this->really_process_extra_question_fields((array)$data);
    }
}
