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
 * Random numbers that are the same on every platform (sfc32, 32-bit integers only).
 *
 * Changing anything here changes the data of existing attempts: add a new engine version instead.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rng {
    /** @var int Lower 32 bits. */
    private const MASK = 0xFFFFFFFF;

    /** @var int[] State. */
    private array $state;

    /**
     * Create a generator.
     *
     * @param string $seed Any text.
     */
    public function __construct(string $seed) {
        $this->state = array_values(unpack('N4', hash('sha256', $seed, true)));
        for ($i = 0; $i < 12; $i++) {
            $this->next();
        }
    }

    /**
     * The next 32 random bits.
     *
     * @return int
     */
    private function next(): int {
        [$a, $b, $c, $counter] = $this->state;
        $result = ($a + $b + $counter) & self::MASK;
        $rotated = (($c << 21) & self::MASK) | ($c >> 11);
        $this->state = [
            $b ^ ($b >> 9),
            ($c + ($c << 3)) & self::MASK,
            ($rotated + $result) & self::MASK,
            ($counter + 1) & self::MASK,
        ];
        return $result;
    }

    /**
     * A number between 0 and 1, never 0 or 1 itself.
     *
     * @return float
     */
    public function uniform(): float {
        return ($this->next() + 0.5) / 4294967296.0;
    }

    /**
     * A number from the standard normal distribution.
     *
     * @return float
     */
    public function normal(): float {
        return distribution::normal_quantile($this->uniform());
    }

    /**
     * Shuffle a list.
     *
     * @param array $items List.
     * @return array
     */
    public function shuffle(array $items): array {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = (int)floor($this->uniform() * ($i + 1));
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
        return $items;
    }
}
