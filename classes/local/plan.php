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

/**
 * A plan for a study: the choices of the student, cleaned against what the question offers.
 *
 * A plan is an array with structure, comparison, blinding, sampling, measured and participants; choices not made yet are missing.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plan {
    /** @var string[][] Choices with their values, in the order in which they are asked. */
    public const CHOICES = [
        'structure' => ['random', 'ownchoice', 'beforeafter'],
        'comparison' => ['nothing', 'placebo'],
        'blinding' => ['open', 'participants', 'both'],
        'sampling' => ['volunteers', 'randomsample'],
    ];

    /**
     * What a choice offers in this question, given the choices before it.
     *
     * @param array $definition Definition.
     * @param array $plan Plan so far.
     * @param string $choice Name of the choice.
     * @return string[] Values; none if the choice does not apply.
     */
    public static function offered(array $definition, array $plan, string $choice): array {
        $applies = match ($choice) {
            'comparison' => ($plan['structure'] ?? '') === 'random',
            'blinding' => ($plan['structure'] ?? '') === 'random' && ($plan['comparison'] ?? '') === 'placebo',
            default => true,
        };
        return $applies ? array_values(array_diff(self::CHOICES[$choice], $definition['leaveout'])) : [];
    }

    /**
     * Clean a plan. Unknown and unavailable values are dropped; a choice with one value is made.
     *
     * @param array $definition Definition.
     * @param array $raw Plan as it came from the browser.
     * @return array
     */
    public static function clean(array $definition, array $raw): array {
        $plan = [];
        foreach (array_keys(self::CHOICES) as $choice) {
            $offered = array_diff(self::offered($definition, $plan, $choice), array_keys($definition['impossible']));
            $value = count($offered) === 1 ? reset($offered) : ($raw[$choice] ?? null);
            if (in_array($value, $offered, true)) {
                $plan[$choice] = $value;
            }
        }
        $measured = array_filter(is_array($raw['measured'] ?? null) ? $raw['measured'] : [], 'is_string');
        $twogroups = ($plan['structure'] ?? '') !== 'beforeafter';
        $plan['measured'] = $twogroups ? array_values(array_intersect(self::measurable($definition), $measured)) : [];
        if (is_numeric($raw['participants'] ?? null)) {
            $limits = $definition['participants'];
            $plan['participants'] = (int)max($limits['min'], min($limits['max'], (int)$raw['participants']));
        }
        return $plan;
    }

    /**
     * Ids of the variables that can be recorded.
     *
     * @param array $definition Definition.
     * @return string[]
     */
    public static function measurable(array $definition): array {
        return array_column(array_filter($definition['variables'], static fn(array $v): bool => $v['measurable']), 'id');
    }

    /**
     * The first choice that is still open.
     *
     * @param array $definition Definition.
     * @param array $plan Clean plan.
     * @return string|null Null if the plan is complete.
     */
    public static function missing(array $definition, array $plan): ?string {
        foreach (array_keys(self::CHOICES) as $choice) {
            if (!isset($plan[$choice]) && self::offered($definition, $plan, $choice)) {
                return $choice;
            }
        }
        return isset($plan['participants']) ? null : 'participants';
    }

    /**
     * Price without the participants.
     *
     * @param array $definition Definition.
     * @param array $plan Clean plan.
     * @return int
     */
    public static function fixed_cost(array $definition, array $plan): int {
        $cost = 0;
        foreach (array_keys(self::CHOICES) as $choice) {
            $cost += $definition['prices'][$plan[$choice] ?? ''] ?? 0;
        }
        foreach ($definition['variables'] as $variable) {
            $cost += in_array($variable['id'], $plan['measured'], true) ? $variable['price'] : 0;
        }
        return $cost;
    }

    /**
     * Price of a plan.
     *
     * @param array $definition Definition.
     * @param array $plan Clean plan.
     * @return int
     */
    public static function cost(array $definition, array $plan): int {
        $people = ($plan['participants'] ?? 0) * self::groups($plan);
        return self::fixed_cost($definition, $plan) + $people * $definition['participants']['price'];
    }

    /**
     * Number of groups.
     *
     * @param array $plan Plan.
     * @return int
     */
    public static function groups(array $plan): int {
        return ($plan['structure'] ?? '') === 'beforeafter' ? 1 : 2;
    }

    /**
     * The choices that decide how misleading a study is, as a short text.
     *
     * @param array $plan Plan.
     * @return string
     */
    public static function key(array $plan): string {
        return implode('-', array_filter(array_map(
            static fn(string $choice): string => $plan[$choice] ?? '',
            array_keys(self::CHOICES)
        )));
    }

    /**
     * All combinations of choices this question offers.
     *
     * @param array $definition Definition.
     * @return array[] Plans without measured variables and participants, by key.
     */
    public static function all(array $definition): array {
        $plans = [[]];
        foreach (array_keys(self::CHOICES) as $choice) {
            $next = [];
            foreach ($plans as $plan) {
                $offered = array_diff(self::offered($definition, $plan, $choice), array_keys($definition['impossible']));
                foreach ($offered ?: [null] as $value) {
                    $next[] = $value === null ? $plan : $plan + [$choice => $value];
                }
            }
            $plans = $next;
        }
        return array_combine(array_map([self::class, 'key'], $plans), $plans);
    }
}
