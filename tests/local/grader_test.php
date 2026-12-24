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

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\grader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\engine\simulator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\engine\reference::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\engine\dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\analysis::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\template_library::class)]
/**
 * Tests of simulation and marking with the templates.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab\local\grader
 * @covers     \qtype_studylab\local\engine\simulator
 * @covers     \qtype_studylab\local\engine\reference
 * @covers     \qtype_studylab\local\engine\dataset
 * @covers     \qtype_studylab\local\analysis
 * @covers     \qtype_studylab\local\template_library
 */
final class grader_test extends \advanced_testcase {
    /** @var float[] The first outcomes of a study. */
    private const GOLDEN = [127.0, 124.0, 128.0, 158.0, 147.0];

    /**
     * All templates.
     *
     * @return array[]
     */
    public static function templates(): array {
        $names = array_map(static fn(string $file): string => basename($file, '.json'), glob(__DIR__ . '/../../library/*.json'));
        return array_combine($names, array_map(static fn(string $name): array => [$name], $names));
    }

    /**
     * A careful expert gets full marks, a careless student does not, and overclaiming costs marks.
     *
     * @param string $name Template.
     * @dataProvider templates
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('templates')]
    public function test_marks_reward_good_studies(string $name): void {
        $this->assertSame([], definition_check::problems(template_library::json($name)));
        $definition = definition::decode(template_library::json($name));
        $grader = new grader($definition, study::reference($definition));
        $best = $grader->best_plan();
        $this->assertGreaterThan(0.9, $best['fair']);
        $this->assertGreaterThan(0.9, $best['people']);
        $this->assertLessThanOrEqual($definition['budget'], plan::cost($definition, $best['plan']));
        for ($i = 0; $i < 3; $i++) {
            $this->assertGreaterThan(95, $this->honest($grader, $definition, $best['plan'], $best['analysis'], "expert$i"));
        }
        $careless = plan::clean($definition, [
            'structure' => 'ownchoice', 'sampling' => 'volunteers', 'participants' => $definition['participants']['start'],
        ]);
        $analysis = ['kind' => 'groups', 'adjust' => []];
        $score = $this->honest($grader, $definition, $careless, $analysis, 'careless');
        $this->assertGreaterThan(40, $score);
        $this->assertLessThan(75, $score);
        $result = (new study($definition, $careless, 'careless'))->analyse($analysis);
        $claims = ['analysis' => $analysis, 'reading' => 'exact', 'evidence' => 'matters', 'cause' => 'cause', 'reach' => 'all',
            'weak' => ['none']];
        $this->assertLessThan($score - 20, self::total($grader->grade($careless, $claims, $result)));
    }

    /**
     * Marks of a study with the right conclusion.
     *
     * @param grader $grader Grader.
     * @param array $definition Definition.
     * @param array $plan Plan.
     * @param array $analysis Analysis.
     * @param string $seed Seed.
     * @return float 0 to 100.
     */
    private function honest(grader $grader, array $definition, array $plan, array $analysis, string $seed): float {
        $result = (new study($definition, $plan, $seed))->analyse($analysis);
        return self::total($grader->grade($plan, [
            'analysis' => $analysis,
            'reading' => 'right',
            'evidence' => $grader->right_evidence($result)[0],
            'cause' => $grader->right_cause($plan, $result)[0],
            'reach' => $grader->right_reach($plan),
            'weak' => $grader->weaknesses($plan)[0] ?: ['none'],
        ], $result));
    }

    /**
     * Weighted sum of marks.
     *
     * @param float[] $marks Marks by part.
     * @return float
     */
    private static function total(array $marks): float {
        return array_sum(array_map(static fn(string $part): float => $marks[$part] * grader::WEIGHTS[$part], array_keys($marks)));
    }

    /**
     * Intervals with the statement that fits. The smallest difference that matters is 4.
     *
     * @return array[]
     */
    public static function intervals(): array {
        return [
            'large' => [5.0, 9.0, ['matters']],
            'large and negative' => [-9.0, -5.0, ['matters']],
            'open' => [1.0, 6.0, ['unclear']],
            'small' => [1.0, 3.0, ['small']],
            'nothing that matters' => [-2.0, 3.0, ['nodifference']],
            'cannot tell' => [-2.0, 6.0, ['cannottell']],
            'cannot tell on the other side' => [-6.0, 2.0, ['cannottell']],
            'on a limit' => [4.02, 9.0, ['matters', 'unclear']],
        ];
    }

    /**
     * The statement about the evidence follows from the interval.
     *
     * @param float $low Lower end.
     * @param float $high Upper end.
     * @param string[] $expected Statements.
     * @dataProvider intervals
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('intervals')]
    public function test_evidence_follows_from_the_interval(float $low, float $high, array $expected): void {
        $definition = definition::decode(template_library::json('bloodpressure'));
        $grader = new grader($definition, ['truth' => -5, 'plans' => []]);
        $result = new stats\result('welch', ($low + $high) / 2, $low, $high, 0.5, 1, 10);
        $this->assertEqualsCanonicalizing($expected, $grader->right_evidence($result));
    }

    public function test_same_seed_gives_same_data(): void {
        $definition = definition::decode(template_library::json('bloodpressure'));
        $plan = plan::clean($definition, ['structure' => 'random', 'comparison' => 'placebo', 'blinding' => 'both',
            'sampling' => 'randomsample', 'participants' => 20]);
        $first = (new study($definition, $plan, 'a'))->data();
        $this->assertEquals($first, (new study($definition, $plan, 'a'))->data());
        $this->assertNotEquals($first, (new study($definition, $plan, 'b'))->data());
        $this->assertCount(40, $first->outcome);
        // Data of existing attempts must not change: see the note on versions in the simulator.
        $this->assertSame(self::GOLDEN, array_slice($first->outcome, 0, 5));
    }

    public function test_adjusting_for_a_consequence_hides_a_part_of_the_effect(): void {
        $definition = definition::decode(template_library::json('smoking'));
        $results = study::reference($definition)['plans']['ownchoice-randomsample'];
        $this->assertLessThan(1.0, abs($results['exercise'][0]));
        $this->assertGreaterThan(2.0, abs($results['exercise,breath'][0]));
    }
}
