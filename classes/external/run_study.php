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

namespace qtype_studylab\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_studylab\local\study_desk;

/**
 * Web service for students. Runs the study a student planned.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_study extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'usageid' => new external_value(PARAM_INT, 'Id of the question usage'),
            'slot' => new external_value(PARAM_INT, 'Slot of the question'),
            'answer' => new external_value(PARAM_RAW, 'Answer with the plan as JSON'),
            'known' => new external_value(PARAM_INT, 'Number of studies the browser knows', VALUE_DEFAULT, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Runs the study a student planned.
     *
     * @param int $usageid Id of the question usage.
     * @param int $slot Slot of the question.
     * @param string $answer Answer with the plan as JSON.
     * @param int|null $known Number of studies the browser knows.
     * @return array Result.
     */
    public static function execute(int $usageid, int $slot, string $answer, ?int $known = null): array {
        global $DB;
        $params = ['usageid' => $usageid, 'slot' => $slot, 'answer' => $answer, 'known' => $known];
        $params = self::validate_parameters(self::execute_parameters(), $params);
        $contextid = $DB->get_field('question_usages', 'contextid', ['id' => $params['usageid']], MUST_EXIST);
        self::validate_context(\context::instance_by_id((int)$contextid));
        $raw = strlen($params['answer']) > 8192 ? null : json_decode($params['answer'], true, 5);
        $view = study_desk::run($params['usageid'], $params['slot'], is_array($raw) ? $raw : [], $params['known']);
        return ['view' => json_encode($view)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['view' => new external_value(PARAM_RAW, 'What the student sees, as JSON')]);
    }
}
