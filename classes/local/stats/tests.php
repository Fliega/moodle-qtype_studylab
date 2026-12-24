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

namespace qtype_studylab\local\stats;

use qtype_studylab\local\engine\distribution;

/**
 * The statistical methods students can use.
 *
 * All of them return null when the data have no variation to work with.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tests {
    /** @var float Normal quantile for 95% intervals. */
    private const Z = 1.959963984540054;

    /**
     * Mean and variance.
     *
     * @param float[] $values Values.
     * @return float[] Mean and variance.
     */
    public static function moments(array $values): array {
        $n = count($values);
        $mean = array_sum($values) / $n;
        $sum = 0.0;
        foreach ($values as $value) {
            $sum += ($value - $mean) ** 2;
        }
        return [$mean, $n > 1 ? $sum / ($n - 1) : 0.0];
    }

    /**
     * Result based on the t distribution.
     *
     * @param string $test Name of the method.
     * @param float $difference Difference.
     * @param float $error Standard error.
     * @param float $df Degrees of freedom.
     * @return result
     */
    private static function from_t(string $test, float $difference, float $error, float $df): result {
        $margin = distribution::t_critical($df) * $error;
        $t = $difference / $error;
        $p = distribution::t_two_sided($t, $df);
        return new result($test, $difference, $difference - $margin, $difference + $margin, $p, $t, $df);
    }

    /**
     * Welch t test for two groups.
     *
     * @param float[] $a First group.
     * @param float[] $b Second group.
     * @return result|null
     */
    public static function welch(array $a, array $b): ?result {
        [$meana, $variancea] = self::moments($a);
        [$meanb, $varianceb] = self::moments($b);
        $sharea = $variancea / count($a);
        $shareb = $varianceb / count($b);
        $variance = $sharea + $shareb;
        if ($variance <= 1e-12) {
            return null;
        }
        $df = $variance ** 2 / ($sharea ** 2 / (count($a) - 1) + $shareb ** 2 / (count($b) - 1));
        return self::from_t('welch', $meana - $meanb, sqrt($variance), $df);
    }

    /**
     * Paired t test.
     *
     * @param float[] $after Later values.
     * @param float[] $before Earlier values of the same people.
     * @return result|null
     */
    public static function paired(array $after, array $before): ?result {
        $changes = array_map(static fn(float $x, float $y): float => $x - $y, $after, $before);
        [$mean, $variance] = self::moments($changes);
        if ($variance <= 1e-12) {
            return null;
        }
        return self::from_t('paired', $mean, sqrt($variance / count($changes)), count($changes) - 1);
    }

    /**
     * Difference of two proportions with the interval of Newcombe and the chi-square test without correction.
     *
     * @param float[] $a First group, 0 or 1.
     * @param float[] $b Second group, 0 or 1.
     * @return result|null
     */
    public static function proportions(array $a, array $b): ?result {
        [$na, $nb] = [count($a), count($b)];
        [$pa, $pb] = [array_sum($a) / $na, array_sum($b) / $nb];
        $pooled = (array_sum($a) + array_sum($b)) / ($na + $nb);
        if ($pooled <= 0 || $pooled >= 1) {
            return null;
        }
        $difference = $pa - $pb;
        [$lowa, $higha] = self::wilson($pa, $na);
        [$lowb, $highb] = self::wilson($pb, $nb);
        $low = $difference - sqrt(($pa - $lowa) ** 2 + ($highb - $pb) ** 2);
        $high = $difference + sqrt(($higha - $pa) ** 2 + ($pb - $lowb) ** 2);
        $chisquare = $difference ** 2 / ($pooled * (1 - $pooled) * (1 / $na + 1 / $nb));
        return new result('proportions', $difference, $low, $high, distribution::chi_square_tail($chisquare, 1), $chisquare, 1);
    }

    /**
     * Wilson interval of a proportion.
     *
     * @param float $p Proportion.
     * @param int $n Number of people.
     * @return float[] Lower and upper end.
     */
    private static function wilson(float $p, int $n): array {
        $z2 = self::Z ** 2;
        $centre = $p + $z2 / (2 * $n);
        $margin = self::Z * sqrt($p * (1 - $p) / $n + $z2 / (4 * $n * $n));
        return [($centre - $margin) / (1 + $z2 / $n), ($centre + $margin) / (1 + $z2 / $n)];
    }

    /**
     * Linear regression with robust standard errors (HC3); the result is the coefficient of the first column.
     *
     * @param float[] $outcome Outcome.
     * @param float[][] $columns Columns without the constant, the treatment first.
     * @return result|null
     */
    public static function regression(array $outcome, array $columns): ?result {
        $n = count($outcome);
        $k = count($columns) + 1;
        // Centred columns keep the matrix well-conditioned; they do not change the coefficients.
        foreach ($columns as $j => $column) {
            $mean = array_sum($column) / $n;
            $columns[$j] = array_map(static fn(float $x): float => $x - $mean, $column);
        }
        $rows = array_map(static fn(float ...$row): array => [1.0, ...$row], ...$columns);
        $cross = array_fill(0, $k, array_fill(0, $k, 0.0));
        $right = array_fill(0, $k, 0.0);
        foreach ($rows as $i => $row) {
            foreach ($row as $a => $x) {
                $right[$a] += $x * $outcome[$i];
                foreach ($row as $b => $y) {
                    $cross[$a][$b] += $x * $y;
                }
            }
        }
        $inverse = $n > $k ? self::invert($cross) : null;
        if ($inverse === null) {
            return null;
        }
        $beta = array_map(static fn(array $line): float => self::dot($line, $right), $inverse);
        $variance = 0.0;
        foreach ($rows as $i => $row) {
            $weights = array_map(static fn(array $line): float => self::dot($line, $row), $inverse);
            $leverage = self::dot($weights, $row);
            if ($leverage > 1 - 1e-9) {
                return null;
            }
            $residual = ($outcome[$i] - self::dot($beta, $row)) / (1 - $leverage);
            $variance += ($weights[1] * $residual) ** 2;
        }
        return $variance <= 1e-12 ? null : self::from_t('regression', $beta[1], sqrt($variance), $n - $k);
    }

    /**
     * Product of two vectors.
     *
     * @param float[] $a First vector.
     * @param float[] $b Second vector.
     * @return float
     */
    public static function dot(array $a, array $b): float {
        $sum = 0.0;
        foreach ($a as $i => $x) {
            $sum += $x * $b[$i];
        }
        return $sum;
    }

    /**
     * Inverse of a matrix.
     *
     * @param float[][] $matrix Symmetric matrix.
     * @return float[][]|null Null if there is none.
     */
    public static function invert(array $matrix): ?array {
        $n = count($matrix);
        $scale = [];
        foreach ($matrix as $i => $row) {
            $scale[$i] = $row[$i];
            for ($j = 0; $j < $n; $j++) {
                $matrix[$i][] = $i === $j ? 1.0 : 0.0;
            }
        }
        for ($i = 0; $i < $n; $i++) {
            // The matrix is positive definite, so the diagonal can be used without exchanging rows.
            $pivot = $matrix[$i][$i];
            if ($pivot <= 1e-9 * $scale[$i] || $scale[$i] <= 0) {
                return null;
            }
            foreach ($matrix[$i] as $j => $value) {
                $matrix[$i][$j] = $value / $pivot;
            }
            foreach ($matrix as $other => $row) {
                if ($other !== $i && $row[$i] !== 0.0) {
                    foreach ($matrix[$i] as $j => $value) {
                        $matrix[$other][$j] -= $row[$i] * $value;
                    }
                }
            }
        }
        return array_map(static fn(array $row): array => array_slice($row, $n), $matrix);
    }
}
