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
 * Reads and writes definitions: the story, the hidden model, the choices and the prices of a question.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class definition {
    /** @var int Longest definition in bytes. */
    public const MAX_LENGTH = 65536;

    /** @var string[] Texts of the story. */
    public const STORY = [
        'question', 'background', 'treatment', 'treated', 'other', 'nothing', 'placebo', 'units', 'population', 'easy', 'drawn',
    ];

    /** @var string[] Things that can have a price. */
    public const PRICES = ['random', 'ownchoice', 'beforeafter', 'placebo', 'participants', 'both', 'volunteers', 'randomsample'];

    /**
     * Read a definition. Missing and unusable entries get values that {@see definition_check} recognises.
     *
     * @param string|null $json JSON.
     * @return array|null Complete definition, or null if this is not a JSON object.
     */
    public static function decode(?string $json): ?array {
        $raw = strlen((string)$json) > self::MAX_LENGTH ? null : json_decode((string)$json, true, 12);
        return is_array($raw) ? self::complete($raw) : null;
    }

    /**
     * Write a definition.
     *
     * @param array $definition Definition.
     * @return string JSON.
     */
    public static function encode(array $definition): string {
        return json_encode($definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The part of a definition that decides about data and marks.
     *
     * @param array $definition Definition.
     * @return array
     */
    public static function model(array $definition): array {
        unset($definition['story'], $definition['title'], $definition['subject'], $definition['outcome']['name']);
        unset($definition['outcome']['unit'], $definition['outcome']['better']);
        foreach ($definition['variables'] as $i => $variable) {
            unset($definition['variables'][$i]['name'], $definition['variables'][$i]['unit']);
        }
        $definition['impossible'] = array_keys($definition['impossible']);
        return $definition;
    }

    /**
     * Give every entry its type.
     *
     * @param array $raw Decoded JSON.
     * @return array
     */
    private static function complete(array $raw): array {
        $outcome = self::part($raw, 'outcome');
        $distortion = self::part($raw, 'distortion');
        $people = self::part($raw, 'participants');
        $prices = self::part($raw, 'prices');
        $isbinary = ($outcome['kind'] ?? '') === 'binary';
        return [
            'title' => self::text($raw, 'title'),
            'subject' => self::text($raw, 'subject'),
            'story' => array_combine(self::STORY, array_map(
                static fn(string $name): string => self::text(self::part($raw, 'story'), $name),
                self::STORY
            )),
            'variables' => array_map(
                [self::class, 'variable'],
                array_values(array_filter(self::part($raw, 'variables'), 'is_array'))
            ),
            'outcome' => [
                'name' => self::text($outcome, 'name'),
                'unit' => self::text($outcome, 'unit'),
                'kind' => $isbinary ? 'binary' : 'continuous',
                'mean' => self::number($outcome, 'mean'),
                'sd' => self::number($outcome, 'sd'),
                'decimals' => $isbinary ? 0 : max(0, min(3, (int)self::number($outcome, 'decimals'))),
                'better' => ($outcome['better'] ?? '') === 'lower' ? 'lower' : 'higher',
                'effect' => self::number($outcome, 'effect'),
                'relevant' => self::number($outcome, 'relevant'),
                'causes' => self::numbers(self::part($outcome, 'causes')),
                'depends' => self::numbers(self::part($outcome, 'depends')),
                'stability' => max(0.0, min(0.95, self::number($outcome, 'stability', 0.6))),
            ],
            'choosing' => self::chance(self::part($raw, 'choosing')),
            'volunteering' => self::chance(self::part($raw, 'volunteering')),
            'distortion' => [
                'expectation' => self::number($distortion, 'expectation'),
                'observer' => self::number($distortion, 'observer'),
                'trend' => self::number($distortion, 'trend'),
            ],
            'leaveout' => array_values(array_intersect(self::PRICES, array_filter(self::part($raw, 'leaveout'), 'is_string'))),
            'impossible' => array_intersect_key(
                array_filter(array_map(
                    static fn($text): string => is_string($text) ? self::printable($text) : '',
                    self::part($raw, 'impossible')
                )),
                array_flip(self::PRICES)
            ),
            'prices' => array_combine(self::PRICES, array_map(
                static fn(string $name): int => (int)self::number($prices, $name),
                self::PRICES
            )),
            'budget' => (int)self::number($raw, 'budget'),
            'participants' => [
                'min' => (int)self::number($people, 'min', 10),
                'max' => (int)self::number($people, 'max', 300),
                'price' => (int)self::number($people, 'price', 1),
                'start' => (int)self::number($people, 'start', 50),
            ],
        ];
    }

    /**
     * Give the entries of a variable their type.
     *
     * @param array $raw Variable.
     * @return array
     */
    private static function variable(array $raw): array {
        return [
            'id' => self::text($raw, 'id'),
            'name' => self::text($raw, 'name'),
            'unit' => self::text($raw, 'unit'),
            'kind' => ($raw['kind'] ?? '') === 'binary' ? 'binary' : 'continuous',
            'mean' => self::number($raw, 'mean'),
            'sd' => self::number($raw, 'sd'),
            'decimals' => max(0, min(3, (int)self::number($raw, 'decimals'))),
            'causes' => self::numbers(self::part($raw, 'causes')),
            'moved' => self::number($raw, 'moved'),
            'measurable' => (bool)($raw['measurable'] ?? true),
            'price' => (int)self::number($raw, 'price'),
        ];
    }

    /**
     * A chance that depends on variables.
     *
     * @param array $raw Entry with base and causes.
     * @return array
     */
    private static function chance(array $raw): array {
        return ['base' => self::number($raw, 'base', 40), 'causes' => self::numbers(self::part($raw, 'causes'))];
    }

    /**
     * An entry that is a list or an object.
     *
     * @param array $raw Array.
     * @param string $name Name.
     * @return array
     */
    private static function part(array $raw, string $name): array {
        return is_array($raw[$name] ?? null) ? $raw[$name] : [];
    }

    /**
     * A text without the characters that a database or an XML file cannot hold.
     *
     * @param string $text Text.
     * @return string
     */
    private static function printable(string $text): string {
        return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]+/', '', $text));
    }

    /**
     * An entry that is a text.
     *
     * @param array $raw Array.
     * @param string $name Name.
     * @return string
     */
    private static function text(array $raw, string $name): string {
        return is_scalar($raw[$name] ?? null) ? self::printable((string)$raw[$name]) : '';
    }

    /**
     * An entry that is a number.
     *
     * @param array $raw Array.
     * @param string $name Name.
     * @param float $default Value if there is none.
     * @return float
     */
    private static function number(array $raw, string $name, float $default = 0.0): float {
        $value = is_numeric($raw[$name] ?? null) ? (float)$raw[$name] : $default;
        return is_finite($value) ? max(-1e7, min(1e7, $value)) : $default;
    }

    /**
     * Strengths other than 0.
     *
     * @param array $raw Numbers by id.
     * @return float[]
     */
    private static function numbers(array $raw): array {
        $numbers = [];
        foreach (array_keys($raw) as $id) {
            $numbers[(string)$id] = self::number($raw, (string)$id);
        }
        return array_filter($numbers);
    }
}
