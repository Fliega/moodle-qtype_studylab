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
use qtype_studylab\local\definition;
use qtype_studylab\local\template_library;

/**
 * Web service for teachers that returns a template.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class use_template extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question category'),
            'name' => new external_value(PARAM_ALPHA, 'Name of the template'),
        ]);
    }

    /**
     * Get a template.
     *
     * @param int $contextid Context of the question category.
     * @param string $name Name of the template.
     * @return array Template.
     */
    public static function execute(int $contextid, string $name): array {
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'name' => $name]);
        author_access::require_author($params['contextid']);
        $definition = definition::decode(template_library::json($params['name']));
        return [
            'definition' => definition::encode($definition),
            'title' => $definition['title'],
            'questiontext' => template_library::questiontext($definition),
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'definition' => new external_value(PARAM_RAW, 'Definition as JSON'),
            'title' => new external_value(PARAM_TEXT, 'Name for the question'),
            'questiontext' => new external_value(PARAM_RAW, 'Question text as HTML'),
        ]);
    }
}
