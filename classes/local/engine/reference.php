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

namespace qtype_studylab\local\engine;

use qtype_studylab\local\plan;
use qtype_studylab\local\stats\tests;

/**
 * What each way of doing the study leads to on average, from one very large simulated study per way.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reference {
    /** @var int People in each group of a large study. */
    private const PEOPLE = 10000;

    /**
     * Compute the results of all plans a question offers.
     *
     * @param array $definition Definition.
     * @return array With truth (float) and plans: for each key of a plan and each list of adjusted variables, separated by
     *      commas, the bias and the standard error for one person per group.
     */
    public static function compute(array $definition): array {
        $truth = simulator::true_effect($definition);
        $plans = [];
        foreach (plan::all($definition) as $key => $plan) {
            $plan += ['measured' => [], 'participants' => self::PEOPLE];
            $data = (new simulator($definition, $plan, 'reference'))->run();
            $plans[$key] = $plan['structure'] === 'beforeafter'
                ? ['' => self::change($data, $truth)]
                : self::adjusted($data, plan::measurable($definition), $truth);
        }
        return ['truth' => $truth, 'plans' => $plans];
    }

    /**
     * Bias and error of a comparison before and after.
     *
     * @param dataset $data Large study.
     * @param float $truth True effect.
     * @return float[]
     */
    private static function change(dataset $data, float $truth): array {
        $bias = (array_sum($data->expected) - array_sum($data->expectedbefore)) / self::PEOPLE - $truth;
        $changes = array_map(static fn(float $a, float $b): float => $a - $b, $data->outcome, $data->before);
        return [$bias, sqrt(tests::moments($changes)[1])];
    }

    /**
     * Bias and error of comparisons of two groups, for every set of adjusted variables.
     *
     * The bias comes from the expected outcomes, which leaves out most of the chance in the large study.
     *
     * @param dataset $data Large study.
     * @param string[] $ids Variables that can be recorded.
     * @param float $truth True effect.
     * @return array<string, float[]>
     */
    private static function adjusted(dataset $data, array $ids, float $truth): array {
        $columns = [$data->treatment];
        foreach ($ids as $id) {
            $columns[] = $data->variables[$id];
        }
        $centre = static function (array $values): array {
            $mean = array_sum($values) / count($values);
            return array_map(static fn(float $x): float => $x - $mean, $values);
        };
        $columns = array_map($centre, $columns);
        [$expected, $outcome] = [$centre($data->expected), $centre($data->outcome)];
        $cross = $rightexpected = $rightoutcome = [];
        foreach ($columns as $i => $column) {
            $rightexpected[$i] = tests::dot($column, $expected);
            $rightoutcome[$i] = tests::dot($column, $outcome);
            foreach ($columns as $j => $other) {
                $cross[$i][$j] = $j < $i ? $cross[$j][$i] : tests::dot($column, $other);
            }
        }
        $total = tests::dot($outcome, $outcome);
        $results = [];
        for ($set = 0; $set < 2 ** count($ids); $set++) {
            $chosen = array_filter(array_keys($ids), static fn(int $i): bool => (bool)($set & (1 << $i)));
            $use = [0, ...array_map(static fn(int $i): int => $i + 1, array_values($chosen))];
            $matrix = array_map(static fn(int $i): array => array_map(static fn(int $j): float => $cross[$i][$j], $use), $use);
            $inverse = tests::invert($matrix);
            if ($inverse === null) {
                continue;
            }
            $pick = static fn(array $values): array => array_map(static fn(int $i): float => $values[$i], $use);
            $explained = 0.0;
            foreach ($inverse as $i => $line) {
                $explained += tests::dot($line, $pick($rightoutcome)) * $rightoutcome[$use[$i]];
            }
            $error = sqrt(($total - $explained) / (2 * self::PEOPLE) * $inverse[0][0]);
            $names = implode(',', array_map(static fn(int $i): string => $ids[$i], $chosen));
            $results[$names] = [tests::dot($inverse[0], $pick($rightexpected)) - $truth, $error * sqrt(self::PEOPLE)];
        }
        return $results;
    }
}
