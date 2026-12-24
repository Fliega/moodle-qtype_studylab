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

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\plan::class)]
/**
 * Tests of plans.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab\local\plan
 */
final class plan_test extends \advanced_testcase {
    public function test_clean_drops_what_does_not_fit(): void {
        $definition = definition::decode(template_library::json('bloodpressure'));
        $plan = plan::clean($definition, [
            'structure' => 'beforeafter', 'comparison' => 'placebo', 'blinding' => 'both', 'sampling' => ['x'],
            'measured' => ['age', 'nonsense'], 'participants' => 99999,
        ]);
        $this->assertSame(['structure' => 'beforeafter', 'measured' => [], 'participants' => 300], $plan);
        $this->assertSame('sampling', plan::missing($definition, $plan));
    }

    public function test_cost_counts_choices_variables_and_people(): void {
        $definition = definition::decode(template_library::json('bloodpressure'));
        $plan = plan::clean($definition, ['structure' => 'random', 'comparison' => 'placebo', 'blinding' => 'both',
            'sampling' => 'randomsample', 'measured' => ['age'], 'participants' => 50]);
        $this->assertNull(plan::missing($definition, $plan));
        $this->assertSame(40 + 30 + 20 + 40 + 10 + 100, plan::cost($definition, $plan));
    }

    public function test_impossible_choices_cannot_be_made(): void {
        $definition = definition::decode(template_library::json('smoking'));
        $plan = plan::clean($definition, ['structure' => 'random']);
        $this->assertSame('ownchoice', $plan['structure']);
        $this->assertCount(2, plan::all($definition));
    }
}
