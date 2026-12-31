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

use qtype_studylab\local\engine\dataset;
use qtype_studylab\local\stats\result;
use qtype_studylab\local\stats\tests;

/**
 * A way of comparing: kind and adjusted variables.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class analysis {
    /** @var string[][] Kinds by number of groups. */
    private const KINDS = [1 => ['change', 'strangers'], 2 => ['groups', 'adjusted']];

    /**
     * Kinds students can choose in a study.
     *
     * @param array $plan Plan of the study.
     * @return string[]
     */
    public static function kinds(array $plan): array {
        return self::KINDS[plan::groups($plan)];
    }

    /**
     * What a student has chosen so far. It may be the adjusted comparison without a variable, which cannot be done yet.
     *
     * @param array $plan Plan of the study.
     * @param array $raw Analysis as it came from the browser.
     * @return array|null With kind and adjust; null if none was chosen, or one that this plan does not allow.
     */
    public static function choice(array $plan, array $raw): ?array {
        $kind = $raw['kind'] ?? null;
        if (!in_array($kind, self::kinds($plan), true)) {
            return null;
        }
        if ($kind !== 'adjusted') {
            return ['kind' => $kind, 'adjust' => []];
        }
        if (!$plan['measured']) {
            return null;
        }
        $named = array_filter(is_array($raw['adjust'] ?? null) ? $raw['adjust'] : [], 'is_string');
        return ['kind' => $kind, 'adjust' => array_values(array_intersect($plan['measured'], $named))];
    }

    /**
     * Whether a choice says enough to do the comparison.
     *
     * @param array $choice Choice from choice().
     * @return bool
     */
    public static function is_ready(array $choice): bool {
        return $choice['kind'] !== 'adjusted' || $choice['adjust'] !== [];
    }

    /**
     * Clean an analysis that is to be done or marked.
     *
     * @param array $plan Plan of the study.
     * @param array $raw Analysis as it came from the browser.
     * @return array|null With kind and adjust; null if none was chosen or something is missing.
     */
    public static function clean(array $plan, array $raw): ?array {
        $choice = self::choice($plan, $raw);
        return $choice !== null && self::is_ready($choice) ? $choice : null;
    }

    /**
     * Do an analysis.
     *
     * @param array $definition Definition.
     * @param array $analysis Clean analysis.
     * @param dataset $data Data.
     * @return result|null Null if the data have no variation to work with.
     */
    public static function run(array $definition, array $analysis, dataset $data): ?result {
        $isbinary = $definition['outcome']['kind'] === 'binary';
        if ($analysis['kind'] === 'change') {
            return tests::paired($data->outcome, $data->before);
        }
        if ($analysis['kind'] === 'adjusted') {
            $columns = array_map(static fn(string $id): array => $data->variables[$id], $analysis['adjust']);
            return tests::regression($data->outcome, [$data->treatment, ...$columns]);
        }
        [$a, $b] = $analysis['kind'] === 'strangers'
            ? [$data->outcome, $data->before]
            : [$data->group($data->outcome, 1), $data->group($data->outcome, 0)];
        return $isbinary ? self::percentages($a, $b) : tests::welch($a, $b);
    }

    /**
     * Compare two percentages.
     *
     * @param float[] $a First group, 0 or 100.
     * @param float[] $b Second group, 0 or 100.
     * @return result|null In percentage points.
     */
    private static function percentages(array $a, array $b): ?result {
        $share = static fn(float $x): float => $x / 100;
        $r = tests::proportions(array_map($share, $a), array_map($share, $b));
        return $r === null ? null
            : new result($r->test, $r->difference * 100, $r->low * 100, $r->high * 100, $r->p, $r->statistic, $r->df);
    }
}
