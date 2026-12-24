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
 * Tells a teacher how a question would behave: the best plan, and what typical plans would lead to.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report {
    /**
     * Report on a definition.
     *
     * @param string $json Definition.
     * @return array Data for the template.
     */
    public static function of(string $json): array {
        $problems = definition_check::problems($json);
        if ($problems) {
            return ['problems' => $problems, 'hasproblems' => true];
        }
        $definition = definition::decode($json);
        $reference = study::reference($definition);
        $grader = new grader($definition, $reference);
        $view = new view($definition);
        $best = $grader->best_plan();
        $rows = [];
        foreach (plan::all($definition) as $key => $plan) {
            $plan += ['measured' => []];
            $left = $definition['budget'] - plan::fixed_cost($definition, $plan);
            $limits = $definition['participants'];
            $people = $limits['price'] ? intdiv(max(0, $left), $limits['price'] * plan::groups($plan)) : $limits['max'];
            if ($left < 0 || $people < $limits['min']) {
                continue;
            }
            $plan['participants'] = min($people, $limits['max']);
            $marks = $grader->grade_plan($plan);
            $rows[] = [
                'plan' => $view->sentence($plan),
                'bias' => $view->number($reference['plans'][$key][''][0]),
                'fair' => (int)round(100 * $marks['fair']),
                'people' => (int)round(100 * $marks['people']),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [$b['fair'], $b['people']] <=> [$a['fair'], $a['people']]);
        return [
            'hasproblems' => false,
            'truth' => $view->say('truth:effect', ['effect' => $view->number($reference['truth'])]),
            'best' => $view->sentence($best['plan']),
            'analysis' => $view->analysis_name($best['analysis']),
            'isweak' => $best['fair'] < 0.8 || $best['people'] < 0.8,
            'rows' => $rows,
        ];
    }
}
