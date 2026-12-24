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
 * Simulates the study a student planned.
 *
 * Outcomes that happen or not are 0 or 100, so all differences are percentage points. Strengths of causes are per standard
 * deviation of the cause.
 *
 * Changing how data are made changes the data of existing attempts. The version is stored with each run, so a change needs a
 * new class and a new version.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class simulator {
    /** @var int Version of the way data are made. */
    public const VERSION = 1;

    /** @var rng Random numbers. */
    private rng $rng;

    /** @var float[] Shift of the outcome with and without treatment that comes from the way the study is done. */
    private array $shift;

    /**
     * Prepare a simulation.
     *
     * @param array $definition Definition.
     * @param array $plan Complete plan.
     * @param string $seed Seed.
     */
    public function __construct(
        /** @var array Definition. */
        private readonly array $definition,
        /** @var array Complete plan. */
        private readonly array $plan,
        string $seed
    ) {
        $this->rng = new rng(self::VERSION . '|' . $seed . '|' . json_encode($plan));
        $expectation = $definition['distortion']['expectation'];
        $observer = $definition['distortion']['observer'];
        $trend = $definition['distortion']['trend'];
        $this->shift = match ($plan['blinding'] ?? 'open') {
            'both' => [$trend + $expectation, $trend + $expectation],
            'participants' => [$trend + $expectation, $trend + $expectation + $observer],
            default => [$trend, $trend + $expectation + $observer],
        };
    }

    /**
     * Run the study.
     *
     * @return dataset
     */
    public function run(): dataset {
        $n = $this->plan['participants'];
        $structure = $this->plan['structure'];
        $data = new dataset(array_column($this->definition['variables'], 'id'));
        if ($structure !== 'ownchoice') {
            $treatments = $structure === 'random' ? [1, 0] : [1];
            foreach ($treatments as $treatment) {
                for ($i = 0; $i < $n; $i++) {
                    $this->add($data, $this->recruit(), $treatment);
                }
            }
            return $data;
        }
        $places = [$n, $n];
        while ($places[0] + $places[1] > 0) {
            $person = $this->recruit();
            $treatment = $this->happens($this->definition['choosing']['base'], $this->definition['choosing']['causes'], $person);
            if ($places[$treatment] > 0) {
                $places[$treatment]--;
                $this->add($data, $person, $treatment);
            }
        }
        return $data;
    }

    /**
     * The effect of the treatment in the whole population.
     *
     * @param array $definition Definition.
     * @return float
     */
    public static function true_effect(array $definition): float {
        $outcome = $definition['outcome'];
        if ($outcome['kind'] === 'continuous') {
            $effect = $outcome['effect'];
            foreach ($definition['variables'] as $variable) {
                $effect += $variable['moved'] * ($outcome['causes'][$variable['id']] ?? 0);
            }
            return (float)$effect;
        }
        $plan = ['structure' => 'random', 'sampling' => 'randomsample', 'participants' => 1];
        $simulator = new self($definition, $plan, 'truth');
        $sum = 0.0;
        for ($i = 0; $i < 20000; $i++) {
            $person = $simulator->recruit();
            foreach ([1, 0] as $treatment) {
                $expected = $simulator->expected($simulator->treat($person, $treatment), $treatment, 0.0);
                $sum += $treatment ? $expected : -$expected;
            }
        }
        return $sum / 20000;
    }

    /**
     * Find one person.
     *
     * @return float[] Standardised value of each variable that the treatment does not change, by id.
     */
    private function recruit(): array {
        do {
            $person = [];
            foreach ($this->definition['variables'] as $variable) {
                if (!$variable['moved']) {
                    $person[$variable['id']] = $this->draw($variable, $person, 0);
                }
            }
            $volunteering = $this->definition['volunteering'];
            $joins = $this->plan['sampling'] === 'randomsample'
                || $this->happens($volunteering['base'], $volunteering['causes'], $person);
        } while (!$joins);
        return $person;
    }

    /**
     * Add the values of the variables the treatment changes.
     *
     * @param float[] $person Person.
     * @param int $treatment Whether the person is treated.
     * @return float[]
     */
    private function treat(array $person, int $treatment): array {
        foreach ($this->definition['variables'] as $variable) {
            if ($variable['moved']) {
                $person[$variable['id']] = $this->draw($variable, $person, $treatment);
            }
        }
        return $person;
    }

    /**
     * Draw the standardised value of a variable.
     *
     * @param array $variable Variable.
     * @param float[] $person Values so far.
     * @param int $treatment Whether the person is treated.
     * @return float
     */
    private function draw(array $variable, array $person, int $treatment): float {
        if ($variable['kind'] === 'binary') {
            $rate = $variable['mean'] / 100;
            $yes = $this->happens($variable['mean'], $variable['causes'], $person);
            return ($yes - $rate) / sqrt($rate * (1 - $rate));
        }
        [$value, $explained] = [$variable['moved'] * $treatment, 0.0];
        foreach ($variable['causes'] as $id => $strength) {
            $value += $strength * $person[$id];
            $explained += $strength ** 2;
        }
        return $value + sqrt(1 - $explained) * $this->rng->normal();
    }

    /**
     * Whether something happens to a person.
     *
     * @param float $base Percentage on average.
     * @param float[] $causes Percentage points per standard deviation, by variable.
     * @param float[] $person Person.
     * @return int 0 or 1.
     */
    private function happens(float $base, array $causes, array $person): int {
        foreach ($causes as $id => $strength) {
            $base += $strength * $person[$id];
        }
        return $this->rng->uniform() * 100 < max(2.0, min(98.0, $base)) ? 1 : 0;
    }

    /**
     * Expected outcome of a person.
     *
     * @param float[] $person Person with all variables.
     * @param int $treatment Whether the person is treated.
     * @param float $shift Shift from the way the study is done.
     * @return float
     */
    private function expected(array $person, int $treatment, float $shift): float {
        $outcome = $this->definition['outcome'];
        $value = $outcome['mean'] + $shift + $treatment * $outcome['effect'];
        foreach ($outcome['causes'] as $id => $strength) {
            $value += $strength * $person[$id];
        }
        if ($treatment) {
            foreach ($outcome['depends'] as $id => $strength) {
                $value += $strength * $person[$id];
            }
        }
        return $outcome['kind'] === 'binary' ? max(1.0, min(99.0, $value)) : $value;
    }

    /**
     * Observe the outcome of a person.
     *
     * @param float $expected Expected outcome.
     * @param float $lasting Part of the chance that stays the same for this person.
     * @return float
     */
    private function observe(float $expected, float $lasting): float {
        $outcome = $this->definition['outcome'];
        if ($outcome['kind'] === 'binary') {
            return $this->rng->uniform() * 100 < $expected ? 100.0 : 0.0;
        }
        $stability = $outcome['stability'];
        $noise = sqrt($stability) * $lasting + sqrt(1 - $stability) * $this->rng->normal();
        return round($expected + $outcome['sd'] * $noise, $outcome['decimals']);
    }

    /**
     * Treat a person, measure everything and add it to the data.
     *
     * @param dataset $data Data.
     * @param float[] $person Person.
     * @param int $treatment Whether the person is treated.
     */
    private function add(dataset $data, array $person, int $treatment): void {
        $lasting = $this->rng->normal();
        $before = null;
        if ($this->plan['structure'] === 'beforeafter') {
            $expectedbefore = $this->expected($this->treat($person, 0), 0, 0.0);
            $before = [$expectedbefore, $this->observe($expectedbefore, $lasting)];
        }
        $person = $this->treat($person, $treatment);
        $expected = $this->expected($person, $treatment, $this->shift[$treatment]);
        $values = [];
        foreach ($this->definition['variables'] as $variable) {
            $z = $person[$variable['id']];
            $values[$variable['id']] = $variable['kind'] === 'binary'
                ? ($z > 0 ? 1.0 : 0.0)
                : round($variable['mean'] + $variable['sd'] * $z, $variable['decimals']);
        }
        $data->add($treatment, $expected, $this->observe($expected, $lasting), $before, $values);
    }
}
