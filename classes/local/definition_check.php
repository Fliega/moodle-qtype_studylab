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
 * Tells what is wrong with a definition. Forms, imports and backups all use these checks.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class definition_check {
    /** @var int Most variables; each one doubles the number of comparisons. */
    private const MAX_VARIABLES = 8;

    /** @var int Most variables that can be recorded. */
    private const MAX_MEASURABLE = 5;

    /** @var int Most participants in a group. */
    private const MAX_PARTICIPANTS = 1000;

    /** @var int Longest text of the story in characters. */
    private const MAX_TEXT = 1000;

    /** @var string[] Problems found. */
    private array $problems = [];

    /**
     * Check a definition.
     *
     * @param array $definition Complete definition.
     */
    private function __construct(
        /** @var array Complete definition. */
        private readonly array $definition
    ) {
        $this->check_story();
        $this->check_variables();
        $this->check_outcome();
        $this->check_chances();
        $this->check_choices();
    }

    /**
     * Problems of a definition.
     *
     * @param string|null $json JSON.
     * @return string[] Messages as plain text; none if the question can be used.
     */
    public static function problems(?string $json): array {
        $definition = definition::decode($json);
        if ($definition === null) {
            return [get_string('error:json', 'qtype_studylab')];
        }
        $check = new self($definition);
        if (!$check->problems && !(new grader($definition, study::reference($definition)))->best_plan()) {
            $check->add('budget');
        }
        return array_values(array_unique($check->problems));
    }

    /**
     * Add a problem.
     *
     * @param string $name Name of the message.
     * @param string $detail What it refers to.
     */
    private function add(string $name, string $detail = ''): void {
        $this->problems[] = get_string('error:' . $name, 'qtype_studylab', $detail);
    }

    /**
     * Texts.
     */
    private function check_story(): void {
        foreach ($this->definition['story'] as $name => $text) {
            $needed = $name !== 'background' && ($name !== 'placebo' || !in_array('placebo', $this->definition['leaveout'], true));
            if ($text === '' && $needed) {
                $this->add('missing', get_string('story:' . $name, 'qtype_studylab'));
            }
            if (\core_text::strlen($text) > self::MAX_TEXT) {
                $this->add('long', get_string('story:' . $name, 'qtype_studylab'));
            }
        }
        if ($this->definition['outcome']['name'] === '') {
            $this->add('missing', get_string('field:outcomename', 'qtype_studylab'));
        }
    }

    /**
     * Variables: causes come first, so nothing can be its own cause.
     */
    private function check_variables(): void {
        $variables = $this->definition['variables'];
        if (count($variables) > self::MAX_VARIABLES || count(plan::measurable($this->definition)) > self::MAX_MEASURABLE) {
            $this->add('variables', (string)self::MAX_MEASURABLE);
        }
        $earlier = [];
        foreach ($variables as $variable) {
            $label = $variable['name'] === '' ? $variable['id'] : $variable['name'];
            $valid = preg_match('/^[a-z][a-z0-9]{0,19}$/', $variable['id']) && $variable['name'] !== '';
            if (!$valid || isset($earlier[$variable['id']])) {
                $this->add('variable', $label);
            }
            $isbinary = $variable['kind'] === 'binary';
            if ($isbinary ? $variable['mean'] < 5 || $variable['mean'] > 95 : $variable['sd'] <= 0) {
                $this->add('spread', $label);
            }
            if (array_diff_key($variable['causes'], array_filter($earlier))) {
                $this->add('causes', $label);
            }
            $limit = $isbinary ? 45 ** 2 : 0.8;
            if (array_sum(array_map(static fn(float $x): float => $x * $x, $variable['causes'])) > $limit) {
                $this->add('strong', $label);
            }
            if (abs($variable['moved']) > ($isbinary ? 0 : 3) || $variable['price'] < 0) {
                $this->add('variable', $label);
            }
            // Variables the treatment changes cannot be causes of others.
            $earlier[$variable['id']] = !$variable['moved'];
        }
    }

    /**
     * Outcome.
     */
    private function check_outcome(): void {
        $outcome = $this->definition['outcome'];
        $label = $outcome['name'];
        $ids = array_column($this->definition['variables'], 'moved', 'id');
        if ($outcome['kind'] === 'binary' ? $outcome['mean'] < 5 || $outcome['mean'] > 95 : $outcome['sd'] <= 0) {
            $this->add('spread', $label);
        }
        if ($outcome['relevant'] <= 0) {
            $this->add('relevant');
        }
        $unmoved = array_filter($ids, static fn(float $moved): bool => !$moved);
        if (array_diff_key($outcome['causes'], $ids) || array_diff_key($outcome['depends'], $unmoved)) {
            $this->add('causes', $label);
        }
    }

    /**
     * Who chooses the treatment and who volunteers.
     */
    private function check_chances(): void {
        $unmoved = array_filter(array_column($this->definition['variables'], 'moved', 'id'), static fn(float $x): bool => !$x);
        foreach (['choosing', 'volunteering'] as $name) {
            $chance = $this->definition[$name];
            $label = get_string('field:' . $name, 'qtype_studylab');
            if (array_diff_key($chance['causes'], $unmoved)) {
                $this->add('causes', $label);
            }
            if ($chance['base'] < 10 || $chance['base'] > 90 || array_sum(array_map('abs', $chance['causes'])) > 60) {
                $this->add('chance', $label);
            }
        }
    }

    /**
     * Choices, prices and participants.
     */
    private function check_choices(): void {
        $people = $this->definition['participants'];
        $isordered = $people['min'] >= 5 && $people['min'] <= $people['start'] && $people['start'] <= $people['max'];
        if (!$isordered || $people['max'] > self::MAX_PARTICIPANTS) {
            $this->add('participants', (string)self::MAX_PARTICIPANTS);
        }
        if ($people['price'] < 0 || min($this->definition['prices']) < 0 || $this->definition['budget'] < 1) {
            $this->add('price');
        }
        $out = [...$this->definition['leaveout'], ...array_keys($this->definition['impossible'])];
        foreach (plan::CHOICES as $values) {
            if (!array_diff($values, $out)) {
                $this->add('nochoice');
            }
        }
    }
}
