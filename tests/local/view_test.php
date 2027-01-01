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

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\view::class)]
/**
 * Tests of what students see.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab\local\view
 */
final class view_test extends \advanced_testcase {
    /**
     * Options of a question by the name of their list.
     *
     * @param array $definition Definition.
     * @return array[] Values in the order in which they are shown.
     */
    private function lists(array $definition): array {
        $task = (new view($definition))->task();
        $lists = [];
        foreach ([...$task['choices'], ...$task['statements']] as $list) {
            $lists[$list['name']] = array_column($list['options'], 'value');
        }
        return $lists;
    }

    public function test_options_are_complete_and_stay_where_they_are(): void {
        $definition = definition::decode(template_library::json('bloodpressure'));
        $lists = $this->lists($definition);
        $this->assertSame($lists, $this->lists($definition));
        $weak = [...grader::WEAK, 'none'];
        $expected = plan::CHOICES + ['evidence' => grader::EVIDENCE, 'cause' => grader::CAUSE, 'reach' => grader::REACH,
            'weak' => $weak];
        $this->assertSame(array_keys($expected), array_keys($lists));
        foreach ($expected as $name => $values) {
            $this->assertEqualsCanonicalizing(array_diff($values, $definition['leaveout']), $lists[$name]);
        }
    }

    public function test_place_does_not_give_an_option_away(): void {
        $places = [];
        foreach (array_merge(...array_values(array_map('array_keys', template_library::menu()))) as $name) {
            foreach ($this->lists(definition::decode(template_library::json($name))) as $list => $values) {
                if ($list === 'weak') {
                    $this->assertSame('none', end($values));
                }
                foreach ($values as $place => $value) {
                    $places["$list:$value"][$place] = true;
                }
            }
        }
        unset($places['weak:none']);
        foreach ($places as $option => $seen) {
            $this->assertGreaterThan(1, count($seen), "$option is always in the same place");
        }
    }

    /**
     * The axis has as many decimals as the values, so that small numbers do not all become 0.
     */
    public function test_ends_of_the_axis(): void {
        $definition = json_decode(template_library::json('bloodpressure'), true);
        $small = ['decimals' => 3, 'mean' => 0.04, 'sd' => 0.01, 'effect' => -0.01, 'relevant' => 0.005];
        $definition['outcome'] = $small + $definition['outcome'];
        $definition = definition::decode(json_encode($definition));
        $view = (new view($definition))->study(new study($definition, \qtype_studylab_test_helper::PLAN['plan'], 'seed'), false);
        $values = array_merge(...array_column($view['groups'], 'values'));
        $expected = array_map(
            static fn(float $end): string => str_replace('-', "\u{2212}", format_float($end, 3)),
            [min($values), max($values)]
        );
        $this->assertSame($expected, $view['ends']);
        $this->assertNotSame($view['ends'][0], $view['ends'][1]);
    }
}
