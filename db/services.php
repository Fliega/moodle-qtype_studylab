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
 * Web services of the study design question type.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_studylab_run_study' => [
        'classname' => \qtype_studylab\external\run_study::class,
        'description' => 'Runs the study a student planned and returns its data.',
        'type' => 'write',
        'ajax' => true,
    ],
    'qtype_studylab_analyse' => [
        'classname' => \qtype_studylab\external\analyse::class,
        'description' => 'Does a comparison with the data of a study and returns the result.',
        'type' => 'write',
        'ajax' => true,
    ],
    'qtype_studylab_use_template' => [
        'classname' => \qtype_studylab\external\use_template::class,
        'description' => 'Returns a template for a question that is being edited.',
        'type' => 'read',
        'ajax' => true,
    ],
    'qtype_studylab_check_definition' => [
        'classname' => \qtype_studylab\external\check_definition::class,
        'description' => 'Checks a question that is being edited and tells how plans would be marked.',
        'type' => 'read',
        'ajax' => true,
    ],
];
