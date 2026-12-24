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

/**
 * Result of an analysis: a difference with its 95% interval.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class result {
    /**
     * Create a result.
     *
     * @param string $test Name of the method, part of a language string.
     * @param float $difference Estimated difference.
     * @param float $low Lower end of the interval.
     * @param float $high Upper end of the interval.
     * @param float $p Two-sided p value.
     * @param float $statistic Test statistic.
     * @param float $df Degrees of freedom.
     */
    public function __construct(
        /** @var string Name of the method. */
        public readonly string $test,
        /** @var float Estimated difference. */
        public readonly float $difference,
        /** @var float Lower end of the interval. */
        public readonly float $low,
        /** @var float Upper end of the interval. */
        public readonly float $high,
        /** @var float Two-sided p value. */
        public readonly float $p,
        /** @var float Test statistic. */
        public readonly float $statistic,
        /** @var float Degrees of freedom. */
        public readonly float $df,
    ) {
    }
}
