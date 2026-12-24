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
 * Data of a simulated study, one entry per person in each list.
 *
 * The expected values are what the outcome would be without chance. Students never see them.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dataset {
    /** @var float[] Whether each person was treated, 1 or 0. */
    public array $treatment = [];

    /** @var float[] Outcomes. */
    public array $outcome = [];

    /** @var float[] Expected outcomes. */
    public array $expected = [];

    /** @var float[] Outcomes before the treatment; empty with two groups. */
    public array $before = [];

    /** @var float[] Expected outcomes before the treatment; empty with two groups. */
    public array $expectedbefore = [];

    /** @var float[][] Values of the variables, by id. */
    public array $variables = [];

    /**
     * Create an empty set.
     *
     * @param string[] $ids Ids of the variables.
     */
    public function __construct(array $ids) {
        $this->variables = array_fill_keys($ids, []);
    }

    /**
     * Add a person.
     *
     * @param int $treatment Whether the person was treated.
     * @param float $expected Expected outcome.
     * @param float $outcome Outcome.
     * @param float[]|null $before Expected outcome and outcome before the treatment.
     * @param float[] $values Values of the variables by id.
     */
    public function add(int $treatment, float $expected, float $outcome, ?array $before, array $values): void {
        $this->treatment[] = (float)$treatment;
        $this->expected[] = $expected;
        $this->outcome[] = $outcome;
        if ($before !== null) {
            [$this->expectedbefore[], $this->before[]] = $before;
        }
        foreach ($values as $id => $value) {
            $this->variables[$id][] = $value;
        }
    }

    /**
     * Values of one group.
     *
     * @param float[] $values One of the lists.
     * @param int $treatment Which group.
     * @return float[]
     */
    public function group(array $values, int $treatment): array {
        return array_values(array_filter(
            $values,
            fn(int $i): bool => (int)$this->treatment[$i] === $treatment,
            ARRAY_FILTER_USE_KEY
        ));
    }
}
