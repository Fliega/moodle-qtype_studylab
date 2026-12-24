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

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\stats\tests::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\stats\result::class)]
/**
 * Tests of the statistical methods.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab\local\stats\tests
 * @covers     \qtype_studylab\local\stats\result
 */
final class tests_test extends \advanced_testcase {
    /** @var float[] First group of the data set "sleep" that comes with R. */
    private const SLEEP1 = [0.7, -1.6, -0.2, -1.2, -0.1, 3.4, 3.7, 0.8, 0.0, 2.0];

    /** @var float[] Second group of the data set "sleep" that comes with R. */
    private const SLEEP2 = [1.9, 0.8, 1.1, 0.1, -0.1, 4.4, 5.5, 1.6, 4.6, 3.4];

    public function test_welch_as_in_r(): void {
        // Output of t.test(extra ~ group, data = sleep).
        $result = tests::welch(self::SLEEP1, self::SLEEP2);
        $this->assertEqualsWithDelta(-1.8608, $result->statistic, 5e-5);
        $this->assertEqualsWithDelta(17.776, $result->df, 5e-4);
        $this->assertEqualsWithDelta(0.07939, $result->p, 5e-6);
        $this->assertEqualsWithDelta(-3.3654832, $result->low, 5e-8);
        $this->assertEqualsWithDelta(0.2054832, $result->high, 5e-8);
    }

    public function test_paired_as_in_r(): void {
        // Output of t.test(extra ~ group, data = sleep, paired = TRUE).
        $result = tests::paired(self::SLEEP1, self::SLEEP2);
        $this->assertEqualsWithDelta(-4.0621, $result->statistic, 5e-5);
        $this->assertEqualsWithDelta(0.002833, $result->p, 5e-7);
        $this->assertEqualsWithDelta(-2.4598858, $result->low, 5e-8);
        $this->assertEqualsWithDelta(-0.7001142, $result->high, 5e-8);
    }

    public function test_proportions_as_published(): void {
        // Newcombe (1998), example (a), method 10: 56 of 70 and 48 of 80.
        $result = tests::proportions(self::share(56, 70), self::share(48, 80));
        $this->assertEqualsWithDelta(0.2, $result->difference, 1e-12);
        $this->assertEqualsWithDelta(0.0524, $result->low, 5e-5);
        $this->assertEqualsWithDelta(0.3339, $result->high, 5e-5);
    }

    public function test_regression_on_a_group_is_the_difference_of_means(): void {
        $outcome = [...self::SLEEP1, ...self::SLEEP2];
        $group = [...array_fill(0, 10, 1.0), ...array_fill(0, 10, 0.0)];
        $result = tests::regression($outcome, [$group]);
        $this->assertEqualsWithDelta(-1.58, $result->difference, 1e-10);
        // With one group variable, HC3 is the sum of squares of each group divided by the square of its size less one.
        $error = sqrt(tests::moments(self::SLEEP1)[1] / 9 + tests::moments(self::SLEEP2)[1] / 9);
        $this->assertEqualsWithDelta(-1.58 / $error, $result->statistic, 1e-10);
    }

    public function test_regression_finds_exact_coefficients_beside_noise(): void {
        [$outcome, $x, $z] = [[], [], []];
        for ($i = 0; $i < 40; $i++) {
            $x[] = (float)($i % 2);
            $z[] = (float)($i % 5);
            // The noise is orthogonal to both columns, so the coefficients are exact.
            $outcome[] = 3.0 * $x[$i] - 2.0 * $z[$i] + 7.0 + (intdiv($i, 10) % 2 ? 0.5 : -0.5);
        }
        $this->assertEqualsWithDelta(3.0, tests::regression($outcome, [$x, $z])->difference, 1e-9);
    }

    public function test_regression_as_calculated_with_exact_fractions(): void {
        // Coefficient and HC3 error were calculated outside of this plugin with fractions instead of floating point numbers.
        $outcome = [12.0, 17.0, 11.0, 25.0, 19.0, 16.0, 6.0, 18.0, 8.0, 15.0, 20.0, 9.0];
        $group = [1.0, 1.0, 1.0, 1.0, 1.0, 1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0];
        $other = [2.0, 5.0, 3.0, 8.0, 6.0, 4.0, 1.0, 7.0, 3.0, 5.0, 9.0, 2.0];
        $result = tests::regression($outcome, [$group, $other]);
        $this->assertEqualsWithDelta(3.6698039216, $result->difference, 1e-9);
        $this->assertEqualsWithDelta(3.6444852033, $result->statistic, 1e-9);
    }

    public function test_data_without_variation_have_no_result(): void {
        $same = array_fill(0, 5, 2.0);
        $this->assertNull(tests::welch($same, $same));
        $this->assertNull(tests::paired($same, $same));
        $this->assertNull(tests::proportions(self::share(5, 5), self::share(5, 5)));
        $this->assertNull(tests::regression([1.0, 2.0, 3.0, 5.0], [[1.0, 1.0, 0.0, 0.0], [2.0, 2.0, 2.0, 2.0]]));
        $this->assertNull(tests::regression([1.0, 2.0, 3.0, 5.0], [[1.0, 1.0, 0.0, 0.0], [2.0, 2.0, 0.0, 0.0]]));
    }

    /**
     * A group in which something happened to some.
     *
     * @param int $yes How many.
     * @param int $n Size of the group.
     * @return float[]
     */
    private static function share(int $yes, int $n): array {
        return [...array_fill(0, $yes, 1.0), ...($yes < $n ? array_fill(0, $n - $yes, 0.0) : [])];
    }
}
