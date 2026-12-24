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
 * The templates teachers start from.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_library {
    /** @var string Template of new questions. */
    public const DEFAULT = 'bloodpressure';

    /**
     * Names of the templates by subject, for a menu.
     *
     * @return array<string, array<string, string>> Titles by name, by subject.
     */
    public static function menu(): array {
        $menu = [];
        foreach (glob(self::folder() . '/*.json') as $file) {
            $template = json_decode(file_get_contents($file), true);
            $menu[get_string('subject:' . $template['subject'], 'qtype_studylab')][basename($file, '.json')] = $template['title'];
        }
        \core_collator::ksort($menu);
        array_walk($menu, static function (array &$titles): void {
            \core_collator::asort($titles);
        });
        return $menu;
    }

    /**
     * Definition of a template.
     *
     * @param string $name Name of the template.
     * @return string JSON.
     * @throws \invalid_parameter_exception If there is none with this name.
     */
    public static function json(string $name): string {
        $file = self::folder() . '/' . $name . '.json';
        if (!preg_match('/^[a-z]+$/', $name) || !is_file($file)) {
            throw new \invalid_parameter_exception('There is no template with this name.');
        }
        return trim(file_get_contents($file));
    }

    /**
     * Question text for a definition.
     *
     * @param array $definition Definition.
     * @return string HTML.
     */
    public static function questiontext(array $definition): string {
        return '<p>' . s(get_string('questiontext', 'qtype_studylab', $definition['story']['question'])) . '</p>';
    }

    /**
     * Folder of the templates.
     *
     * @return string
     */
    private static function folder(): string {
        return dirname(__DIR__, 2) . '/library';
    }
}
