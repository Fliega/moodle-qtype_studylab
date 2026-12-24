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

use core_external\external_api;

/**
 * Decides who may use the web services of the editing form.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class author_access {
    /** @var string[] Capabilities of which one is enough to open the form of a question. */
    private const CAPABILITIES = ['moodle/question:add', 'moodle/question:editall', 'moodle/question:editmine'];

    /**
     * Stop unless the current user may write questions.
     *
     * @param int $contextid Context of the question category.
     * @throws \required_capability_exception
     */
    public static function require_author(int $contextid): void {
        $context = \context::instance_by_id($contextid);
        external_api::validate_context($context);
        if (!has_any_capability(self::CAPABILITIES, $context)) {
            throw new \required_capability_exception($context, self::CAPABILITIES[0], 'nopermissions', '');
        }
    }
}
