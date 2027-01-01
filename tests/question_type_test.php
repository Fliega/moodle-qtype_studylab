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

use core_external\external_api;
use core_privacy\local\request\writer;
use qtype_studylab\local\grader;
use qtype_studylab\local\template_library;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/studylab/questiontype.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\external\use_template::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\external\check_definition::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\author_access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\privacy\provider::class)]
/**
 * Tests of saving, export, import, the web services of the form and privacy.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab
 * @covers     \qtype_studylab\external\use_template
 * @covers     \qtype_studylab\external\check_definition
 * @covers     \qtype_studylab\local\author_access
 * @covers     \qtype_studylab\local\report
 * @covers     \qtype_studylab\privacy\provider
 */
final class question_type_test extends \advanced_testcase {
    /**
     * Create a question.
     *
     * @param array $settings Settings.
     * @return \stdClass Question data.
     */
    private function create(array $settings = []): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $settings += ['category' => $generator->create_question_category()->id];
        $question = $generator->create_question('studylab', 'bloodpressure', $settings);
        return \question_bank::load_question_data($question->id);
    }

    public function test_settings_are_saved_in_range(): void {
        $question = $this->create(['runs' => 99, 'planfirst' => 1, 'weights' => ['fair' => 50, 'people' => -3]]);
        $this->assertEquals(3, $question->options->runs);
        $this->assertEquals(1, $question->options->planfirst);
        $weights = grader::weights($question->options->weights);
        $this->assertSame(50, $weights['fair']);
        $this->assertSame(0, $weights['people']);
        $this->assertSame(grader::WEIGHTS, grader::weights('nonsense'));
    }

    public function test_broken_definition_is_not_saved(): void {
        $result = (new \qtype_studylab())->save_question_options((object)['definition' => '{}']);
        $this->assertNotEmpty($result->error);
    }

    public function test_xml_export_and_import(): void {
        $question = $this->create(['runs' => 2, 'allowdownload' => 1]);
        $format = new \qformat_xml();
        $xml = $format->writequestion($question);
        $imported = $format->readquestions(['<quiz>' . $xml . '</quiz>']);
        $this->assertCount(1, $imported);
        foreach (array_keys(\qtype_studylab::OPTION_FIELDS) as $field) {
            $this->assertEquals($question->options->$field, $imported[0]->$field, $field);
        }
        $this->assertCount(1, $imported[0]->hint);
    }

    public function test_statistics_know_every_outcome(): void {
        $data = $this->create();
        $possible = \question_bank::get_qtype('studylab')->get_possible_responses($data);
        $question = \question_bank::make_question($data);
        $question->start_attempt(new \question_attempt_step(), 1);
        foreach ([$question->get_correct_response(), ['answer' => '']] as $response) {
            foreach ($question->classify_response($response) as $part => $class) {
                $this->assertArrayHasKey($class->responseclassid ?? '', $possible[$part]);
            }
        }
        $this->assertStringContainsString('A draw decides', $question->get_right_answer_summary());
    }

    public function test_services_of_the_form_are_for_authors(): void {
        $this->create();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $arguments = [
            'use_template' => ['contextid' => $context->id, 'name' => 'webpage'],
            'check_definition' => ['contextid' => $context->id, 'definition' => template_library::json('webpage')],
        ];
        foreach (['editingteacher' => false, 'student' => true] as $role => $refused) {
            $this->setUser($this->getDataGenerator()->create_and_enrol($course, $role));
            foreach ($arguments as $name => $args) {
                $_POST['sesskey'] = sesskey();
                $response = external_api::call_external_function("qtype_studylab_$name", $args, true);
                $this->assertSame($refused, $response['error'], "$role $name");
                $data[$role][$name] = $response['data'] ?? null;
            }
        }
        $this->assertSame('New web page', $data['editingteacher']['use_template']['title']);
        $this->assertStringContainsString('Best plan', $data['editingteacher']['check_definition']['html']);
    }

    public function test_report_names_problems_as_text(): void {
        global $OUTPUT;
        $definition = json_decode(template_library::json('webpage'), true);
        $definition['variables'][0]['name'] = '<script>x</script>';
        $definition['variables'][0]['mean'] = 1;
        $html = $OUTPUT->render_from_template('qtype_studylab/report', local\report::of(json_encode($definition)));
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_preferences_are_exported(): void {
        $this->create();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        (new \qtype_studylab())->save_defaults_for_new_questions((object)[
            'defaultmark' => 2, 'penalty' => 0.5, 'runs' => 3, 'planfirst' => 1, 'allowdownload' => 0, 'showtruth' => 1,
        ]);
        privacy\provider::export_user_preferences((int)$user->id);
        $preferences = writer::with_context(\context_system::instance())->get_user_preferences('qtype_studylab');
        $this->assertEquals('3', $preferences->runs->value);
        $this->assertEquals('Yes', $preferences->planfirst->value);
        $this->assertEquals('50%', $preferences->penalty->value);
        $collection = privacy\provider::get_metadata(new \core_privacy\local\metadata\collection('qtype_studylab'));
        $this->assertCount(6, $collection->get_collection());
    }

    /**
     * Files that were edited by hand.
     *
     * @return array[]
     */
    public static function edited_files(): array {
        return [
            'a list as the definition' => ['~<definition>.*</definition>~s', '<definition><text>{}</text></definition>', false],
            'a list as the weights' => ['~<weights>.*</weights>~s', '<weights><fair>9</fair></weights>', true],
            'numbers the database cannot hold' => ['~<runs>\d+</runs>~', '<runs>1e999</runs>', true],
            'no settings' => ['~<runs>.*</showtruth>~s', '', true],
        ];
    }

    /**
     * An edited file either gives a question that works or a message. It never stops the import.
     *
     * @param string $find Pattern of what is replaced in the file.
     * @param string $replacement What is there instead.
     * @param bool $works Whether the question can be saved.
     * @dataProvider edited_files
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('edited_files')]
    public function test_import_of_an_edited_file(string $find, string $replacement, bool $works): void {
        $question = $this->create();
        $format = new \qformat_xml();
        $xml = preg_replace($find, $replacement, $format->writequestion($question), 1, $count);
        $this->assertSame(1, $count);
        $imported = $format->readquestions(['<quiz>' . $xml . '</quiz>'])[0];
        $imported->id = $question->id;
        $imported->context = \context::instance_by_id($question->contextid);
        $result = \question_bank::get_qtype('studylab')->save_question_options($imported);
        $this->assertSame($works, empty($result->error));
        $saved = \question_bank::load_question_data($question->id)->options;
        $this->assertContains((int)$saved->runs, [1, 2, 3]);
        $this->assertSame(grader::WEIGHTS, grader::weights($saved->weights));
    }
}
