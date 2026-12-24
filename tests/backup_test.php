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

namespace qtype_studylab;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/question/type/studylab/backup/moodle2/backup_qtype_studylab_plugin.class.php');
require_once($CFG->dirroot . '/question/type/studylab/backup/moodle2/restore_qtype_studylab_plugin.class.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_qtype_studylab_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_qtype_studylab_plugin::class)]
/**
 * Tests of backup and restore.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_qtype_studylab_plugin
 * @covers     \restore_qtype_studylab_plugin
 */
final class backup_test extends \advanced_testcase {
    /**
     * Copy a course with a quiz that contains a question.
     *
     * @param string|null $definition Definition to write into the database before the backup.
     * @return \stdClass[] Settings before and after.
     */
    private function copy(?string $definition = null): array {
        global $DB, $USER, $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questions->create_question('studylab', 'announced', ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        if ($definition !== null) {
            $DB->set_field('qtype_studylab_options', 'definition', $definition, ['questionid' => $question->id]);
        }
        $old = $DB->get_record('qtype_studylab_options', ['questionid' => $question->id], '*', MUST_EXIST);

        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        $newid = \restore_dbops::create_new_course('Copy', 'copy', $course->category);
        $restore = new \restore_controller(
            $backupid,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        $new = $DB->get_records_select('qtype_studylab_options', 'questionid > ?', [$question->id], 'id DESC', '*', 0, 1);
        $this->assertCount(1, $new);
        return [$old, reset($new)];
    }

    public function test_settings_survive(): void {
        [$old, $new] = $this->copy();
        foreach (array_keys(\qtype_studylab::OPTION_FIELDS) as $field) {
            $this->assertEquals($old->$field, $new->$field, $field);
        }
    }

    public function test_broken_study_is_replaced(): void {
        [, $new] = $this->copy('{"variables": "broken"}');
        $this->assertSame([], local\definition_check::problems($new->definition));
    }
}
