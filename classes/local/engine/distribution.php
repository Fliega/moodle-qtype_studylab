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

/**
 * Distribution functions of the normal, t and chi-square distributions.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class distribution {
    /** @var float[] Coefficients of the logarithm of the gamma function (Lanczos, g = 7). */
    private const LANCZOS = [
        0.99999999999980993, 676.5203681218851, -1259.1392167224028, 771.32342877765313,
        -176.61502916214059, 12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7,
    ];

    /** @var float[][] Coefficients of the normal quantile: centre, near tail, far tail (Wichura, AS 241). */
    private const QUANTILE = [
        [
            2509.0809287301226727, 33430.575583588128105, 67265.770927008700853, 45921.953931549871457,
            13731.693765509461125, 1971.5909503065514427, 133.14166789178437745, 3.387132872796366608,
        ],
        [
            5226.495278852854561, 28729.085735721942674, 39307.89580009271061, 21213.794301586595867,
            5394.1960214247511077, 687.1870074920579083, 42.313330701600911252, 1.0,
        ],
        [
            7.7454501427834140764e-4, 0.0227238449892691845833, 0.24178072517745061177, 1.27045825245236838258,
            3.64784832476320460504, 5.7694972214606914055, 4.6303378461565452959, 1.42343711074968357734,
        ],
        [
            1.05075007164441684324e-9, 5.475938084995344946e-4, 0.0151986665636164571966, 0.14810397642748007459,
            0.68976733498510000455, 1.6763848301838038494, 2.05319162663775882187, 1.0,
        ],
        [
            2.01033439929228813265e-7, 2.71155556874348757815e-5, 0.0012426609473880784386, 0.026532189526576123093,
            0.29656057182850489123, 1.7848265399172913358, 5.4637849111641143699, 6.6579046435011037772,
        ],
        [
            2.04426310338993978564e-15, 1.4215117583164458887e-7, 1.8463183175100546818e-5, 7.868691311456132591e-4,
            0.0148753612908506148525, 0.13692988092273580531, 0.59983220655588793769, 1.0,
        ],
    ];

    /**
     * Value of a polynomial.
     *
     * @param float[] $coefficients Coefficients, highest power first.
     * @param float $x Argument.
     * @return float
     */
    private static function polynomial(array $coefficients, float $x): float {
        $sum = 0.0;
        foreach ($coefficients as $coefficient) {
            $sum = $sum * $x + $coefficient;
        }
        return $sum;
    }

    /**
     * Quantile of the standard normal distribution.
     *
     * @param float $p Probability between 0 and 1.
     * @return float
     */
    public static function normal_quantile(float $p): float {
        $q = $p - 0.5;
        if (abs($q) <= 0.425) {
            $r = 0.180625 - $q * $q;
            return $q * self::polynomial(self::QUANTILE[0], $r) / self::polynomial(self::QUANTILE[1], $r);
        }
        $r = sqrt(-log($q < 0 ? $p : 1 - $p));
        [$set, $shift] = $r <= 5 ? [2, 1.6] : [4, 5.0];
        $x = self::polynomial(self::QUANTILE[$set], $r - $shift) / self::polynomial(self::QUANTILE[$set + 1], $r - $shift);
        return $q < 0 ? -$x : $x;
    }

    /**
     * Distribution function of the standard normal distribution.
     *
     * @param float $x Value.
     * @return float
     */
    public static function normal_cdf(float $x): float {
        $tail = self::chi_square_tail($x * $x, 1) / 2;
        return $x < 0 ? $tail : 1 - $tail;
    }

    /**
     * Logarithm of the gamma function.
     *
     * @param float $x Positive number.
     * @return float
     */
    private static function log_gamma(float $x): float {
        if ($x < 0.5) {
            return log(M_PI / sin(M_PI * $x)) - self::log_gamma(1 - $x);
        }
        $x -= 1;
        $sum = self::LANCZOS[0];
        for ($i = 1; $i < 9; $i++) {
            $sum += self::LANCZOS[$i] / ($x + $i);
        }
        $t = $x + 7.5;
        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($sum);
    }

    /**
     * Probability of a larger value in a chi-square distribution.
     *
     * @param float $x Value.
     * @param float $df Degrees of freedom.
     * @return float
     */
    public static function chi_square_tail(float $x, float $df): float {
        if ($x <= 0) {
            return 1.0;
        }
        [$a, $x] = [$df / 2, $x / 2];
        $front = exp($a * log($x) - $x - self::log_gamma($a));
        if ($x < $a + 1) {
            // Series of the lower part.
            $term = $sum = 1 / $a;
            for ($i = 1; $i < 1000 && $term > $sum * 1e-16; $i++) {
                $term *= $x / ($a + $i);
                $sum += $term;
            }
            return 1 - $front * $sum;
        }
        // Continued fraction of the upper part.
        $b = $x + 1 - $a;
        $c = 1e300;
        $d = $h = 1 / $b;
        for ($i = 1; $i < 1000; $i++) {
            $n = -$i * ($i - $a);
            $b += 2;
            $d = 1 / ($n * $d + $b);
            $c = $b + $n / $c;
            $h *= $c * $d;
            if (abs($c * $d - 1) < 1e-15) {
                break;
            }
        }
        return $front * $h;
    }

    /**
     * Regularised incomplete beta function.
     *
     * @param float $x Between 0 and 1.
     * @param float $a First parameter.
     * @param float $b Second parameter.
     * @return float
     */
    private static function beta(float $x, float $a, float $b): float {
        if ($x <= 0 || $x >= 1) {
            return $x <= 0 ? 0.0 : 1.0;
        }
        if ($x > ($a + 1) / ($a + $b + 2)) {
            return 1 - self::beta(1 - $x, $b, $a);
        }
        $front = exp(self::log_gamma($a + $b) - self::log_gamma($a) - self::log_gamma($b) + $a * log($x) + $b * log(1 - $x)) / $a;
        $c = 1.0;
        $d = $h = 1 / (1 - ($a + $b) * $x / ($a + 1));
        for ($m = 1; $m < 1000; $m++) {
            $even = $m * ($b - $m) * $x / (($a + 2 * $m - 1) * ($a + 2 * $m));
            $d = 1 / (1 + $even * $d);
            $c = 1 + $even / $c;
            $h *= $d * $c;
            $odd = -($a + $m) * ($a + $b + $m) * $x / (($a + 2 * $m) * ($a + 2 * $m + 1));
            $d = 1 / (1 + $odd * $d);
            $c = 1 + $odd / $c;
            $h *= $d * $c;
            if (abs($d * $c - 1) < 1e-15) {
                break;
            }
        }
        return $front * $h;
    }

    /**
     * Probability of a t value at least this far from 0, in both directions.
     *
     * @param float $t Value.
     * @param float $df Degrees of freedom.
     * @return float
     */
    public static function t_two_sided(float $t, float $df): float {
        return self::beta($df / ($df + $t * $t), $df / 2, 0.5);
    }

    /**
     * The t value that leaves 2.5% on each side.
     *
     * @param float $df Degrees of freedom.
     * @return float
     */
    public static function t_critical(float $df): float {
        [$low, $high] = [1.9, 13.0];
        for ($i = 0; $i < 60; $i++) {
            $middle = ($low + $high) / 2;
            if (self::t_two_sided($middle, $df) > 0.05) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }
        return ($low + $high) / 2;
    }
}
