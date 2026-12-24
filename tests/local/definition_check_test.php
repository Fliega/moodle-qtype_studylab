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

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\definition_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\definition::class)]
/**
 * Tests of the checks of definitions.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab\local\definition_check
 * @covers     \qtype_studylab\local\definition
 */
final class definition_check_test extends \advanced_testcase {
    /**
     * Changes that break a definition, with a part of the message.
     *
     * @return array[]
     */
    public static function broken(): array {
        return [
            'effect of nothing' => [['outcome', 'relevant'], 0, 'smallest difference'],
            'no spread' => [['outcome', 'sd'], 0, 'spread'],
            'unknown cause' => [['outcome', 'causes'], ['moon' => 1], 'refers to'],
            'cause of itself' => [['variables', 0, 'causes'], ['age' => 0.5], 'refers to'],
            'too strong' => [['variables', 1, 'causes'], ['age' => 1.2], 'too strong'],
            'bad id' => [['variables', 0, 'id'], 'a,b', 'needs a name'],
            'chance' => [['choosing', 'causes'], ['age' => 90], 'percentage'],
            'budget' => [['budget'], 5, 'budget'],
            'too many people' => [['participants', 'max'], 100000, 'participants'],
            'negative price' => [['prices', 'random'], -5, 'negative'],
            'nothing to choose' => [['leaveout'], ['volunteers', 'randomsample'], 'at least one choice'],
            'text missing' => [['story', 'units'], '', 'missing'],
            'text too long' => [['story', 'units'], str_repeat('x', 1001), 'too long'],
        ];
    }

    /**
     * Problems are found and named.
     *
     * @param array $path Place in the definition.
     * @param mixed $value New value.
     * @param string $message Part of the message.
     * @dataProvider broken
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('broken')]
    public function test_problems_are_named(array $path, mixed $value, string $message): void {
        $definition = json_decode(template_library::json('bloodpressure'), true);
        $place = &$definition;
        foreach ($path as $key) {
            $place = &$place[$key];
        }
        $place = $value;
        unset($place);
        $this->assertStringContainsString($message, implode(' ', definition_check::problems(json_encode($definition))));
    }

    public function test_foreign_input_never_breaks_the_check(): void {
        foreach (
            [null, '', '[]', '{}', '"x"', '{"variables": 5, "story": [], "outcome": "x", "prices": {"random": []}}',
            '{"variables": [[], 7, {"id": {}, "causes": 3}]}', str_repeat('[', 5000), str_repeat(' ', 70000)] as $json
        ) {
            $this->assertNotEmpty(definition_check::problems($json));
        }
    }

    public function test_model_ignores_texts_only(): void {
        $definition = definition::decode(template_library::json('bloodpressure'));
        $other = $definition;
        $other['story']['question'] = 'Something else?';
        $other['variables'][0]['name'] = 'Years';
        $this->assertSame(definition::model($definition), definition::model($other));
        $other['outcome']['effect'] = -6.0;
        $this->assertNotSame(definition::model($definition), definition::model($other));
    }
}
