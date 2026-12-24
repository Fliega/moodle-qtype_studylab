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

namespace qtype_studylab\event;

/**
 * A student ran a study.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class study_run extends \core\event\base {
    /**
     * Create the event.
     *
     * @param \question_attempt $qa Attempt.
     * @param \context $context Context of the activity.
     * @param int $number Number of the study in the attempt.
     * @return self
     */
    public static function from_attempt(\question_attempt $qa, \context $context, int $number): self {
        return self::create([
            'context' => $context,
            'objectid' => $qa->get_database_id(),
            'other' => ['usageid' => $qa->get_usage_id(), 'slot' => $qa->get_slot(), 'number' => $number],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'question_attempts';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:studyrun', 'qtype_studylab');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' ran study {$this->other['number']} in the question attempt with id "
            . "'{$this->objectid}'.";
    }

    /**
     * How restore maps the object id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'question_attempts', 'restore' => self::NOT_MAPPED];
    }

    /**
     * How restore maps the other ids.
     *
     * @return array|bool
     */
    public static function get_other_mapping() {
        return ['usageid' => ['db' => 'question_usages', 'restore' => self::NOT_MAPPED]];
    }
}
