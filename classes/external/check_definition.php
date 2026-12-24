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
use qtype_studylab\local\author_access;
use qtype_studylab\local\report;

/**
 * Web service for teachers that checks a definition and tells how plans would be marked.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_definition extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question category'),
            'definition' => new external_value(PARAM_RAW, 'Definition as JSON'),
        ]);
    }

    /**
     * Check a definition.
     *
     * @param int $contextid Context of the question category.
     * @param string $definition Definition as JSON.
     * @return array Result.
     */
    public static function execute(int $contextid, string $definition): array {
        global $OUTPUT;
        $params = ['contextid' => $contextid, 'definition' => $definition];
        $params = self::validate_parameters(self::execute_parameters(), $params);
        author_access::require_author($params['contextid']);
        return ['html' => $OUTPUT->render_from_template('qtype_studylab/report', report::of($params['definition']))];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['html' => new external_value(PARAM_RAW, 'Report as HTML')]);
    }
}
