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

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\engine\rng::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\engine\distribution::class)]
/**
 * Tests of the random numbers.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab\local\engine\rng
 * @covers     \qtype_studylab\local\engine\distribution
 */
final class rng_test extends \advanced_testcase {
    /** @var int[] The first numbers in millionths. */
    private const GOLDEN = [237957, 268033, 482041, 597720];

    public function test_numbers_never_change(): void {
        // Data of existing attempts depend on these. A failure here needs a new engine version, not new numbers.
        $rng = new rng('fixed');
        $numbers = [];
        for ($i = 0; $i < 4; $i++) {
            $numbers[] = (int)floor($rng->uniform() * 1000000);
        }
        $this->assertSame(self::GOLDEN, $numbers);
    }

    public function test_numbers_are_spread_evenly(): void {
        $rng = new rng('spread');
        [$sum, $squares, $normal] = [0.0, 0.0, 0.0];
        for ($i = 0; $i < 20000; $i++) {
            $sum += $rng->uniform();
            $z = $rng->normal();
            $normal += $z;
            $squares += $z * $z;
        }
        $this->assertEqualsWithDelta(0.5, $sum / 20000, 0.01);
        $this->assertEqualsWithDelta(0.0, $normal / 20000, 0.03);
        $this->assertEqualsWithDelta(1.0, $squares / 20000, 0.04);
    }

    public function test_shuffle_keeps_everything(): void {
        $items = (new rng('shuffle'))->shuffle(['a', 'b', 'c', 'd']);
        sort($items);
        $this->assertSame(['a', 'b', 'c', 'd'], $items);
    }

    public function test_quantile_and_distribution_belong_together(): void {
        foreach ([1e-10, 0.001, 0.2, 0.5, 0.8, 0.975, 0.99999] as $p) {
            $this->assertEqualsWithDelta(1.0, distribution::normal_cdf(distribution::normal_quantile($p)) / $p, 1e-7);
        }
        $this->assertEqualsWithDelta(1.959963984540054, distribution::normal_quantile(0.975), 1e-12);
    }

    public function test_known_quantiles_of_t(): void {
        $this->assertEqualsWithDelta(12.7062047, distribution::t_critical(1), 1e-6);
        $this->assertEqualsWithDelta(2.5705818, distribution::t_critical(5), 1e-6);
        $this->assertEqualsWithDelta(1.9839715, distribution::t_critical(100), 1e-6);
    }
}
