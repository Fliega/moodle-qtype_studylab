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

use qtype_studylab\local\engine\rng;
use qtype_studylab\local\stats\result;
use qtype_studylab\local\stats\tests;

/**
 * Says in words what students see. Nothing here may give the hidden model away.
 *
 * All texts are plain text; templates and scripts escape them.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class view {
    /** @var string[] Technical terms shown next to the plain questions. */
    private const TERMS = ['structure', 'comparison', 'blinding', 'sampling', 'measured', 'participants'];

    /** @var \stdClass Words of the story for language strings. */
    private \stdClass $words;

    /**
     * Create a view.
     *
     * @param array $definition Definition.
     */
    public function __construct(
        /** @var array Definition. */
        private readonly array $definition
    ) {
        $outcome = $definition['outcome'];
        $this->words = (object)($definition['story'] + [
            'outcome' => $outcome['name'],
            'unit' => $outcome['kind'] === 'binary' ? self::string('percentagepoints') : $outcome['unit'],
            'relevant' => $this->number($outcome['relevant'], $outcome['kind'] === 'binary' ? 0 : $outcome['decimals']),
        ]);
    }

    /**
     * A language string with the words of the story.
     *
     * @param string $name Name.
     * @param array $more More words.
     * @return string
     */
    public function say(string $name, array $more = []): string {
        return self::string($name, (object)((array)$this->words + $more));
    }

    /**
     * A language string.
     *
     * @param string $name Name.
     * @param mixed $a Values.
     * @return string
     */
    private static function string(string $name, mixed $a = null): string {
        return get_string($name, 'qtype_studylab', $a);
    }

    /**
     * A number for people.
     *
     * @param float $number Number.
     * @param int|null $decimals Decimals; the ones of results if not given.
     * @return string
     */
    public function number(float $number, ?int $decimals = null): string {
        $decimals ??= grader::result_decimals($this->definition);
        $rounded = round($number, $decimals);
        return ($rounded < 0 ? "\u{2212}" : '') . format_float(abs($rounded), $decimals);
    }

    /**
     * What the workspace needs before a study is run.
     *
     * @return array
     */
    public function task(): array {
        $choices = [];
        foreach (plan::CHOICES as $name => $values) {
            $options = [];
            foreach ($this->mixed($name, array_diff($values, $this->definition['leaveout'])) as $value) {
                $options[] = [
                    'value' => $value,
                    'title' => $this->say("choice:$value"),
                    'text' => $this->say("choice:{$value}_text"),
                    'price' => $this->definition['prices'][$value] ?? 0,
                    'impossible' => $this->definition['impossible'][$value] ?? '',
                    'says' => $this->say("says:$value"),
                ];
            }
            $choices[] = ['name' => $name, 'title' => $this->say("ask:$name"), 'term' => self::string("term:$name"),
                'help' => self::string("explain:$name"), 'options' => $options];
        }
        $measurable = array_filter($this->definition['variables'], static fn(array $v): bool => $v['measurable']);
        $texts = [];
        foreach (['measured', 'participants'] as $name) {
            $texts[$name] = ['title' => $this->say("ask:$name"), 'term' => self::string("term:$name"),
                'help' => self::string("explain:$name")];
        }
        return [
            'question' => $this->words->question,
            'background' => $this->words->background,
            'relevant' => $this->say('relevant'),
            'choices' => $choices,
            'texts' => $texts,
            'measurable' => array_map(
                static fn(array $v): array => ['value' => $v['id'], 'title' => $v['name'], 'price' => $v['price']],
                array_values($measurable)
            ),
            'participants' => $this->definition['participants'] + [
                'one' => $this->say('peopleone'),
                'two' => $this->say('peopletwo'),
            ],
            'budget' => $this->definition['budget'],
            'kinds' => ['1' => $this->kinds(1), '2' => $this->kinds(2)],
            'statements' => $this->statements(),
        ];
    }

    /**
     * Options in an order of this question, so that their place does not give the good one away.
     *
     * The order depends on the question the study answers. It is the same for all students, on every page and in every copy.
     *
     * @param string $list Name of the list.
     * @param string[] $values Values.
     * @return string[] The same values.
     */
    private function mixed(string $list, array $values): array {
        $rank = fn(string $value): string => md5($this->words->question . ":$list:$value");
        usort($values, static fn(string $a, string $b): int => strcmp($rank($a), $rank($b)));
        return $values;
    }

    /**
     * Ways of comparing.
     *
     * @param int $groups Number of groups.
     * @return array[]
     */
    private function kinds(int $groups): array {
        return array_map(fn(string $kind): array => [
            'value' => $kind, 'title' => $this->say("kind:$kind"), 'text' => $this->say("kind:{$kind}_text"),
        ], analysis::kinds(['structure' => $groups === 1 ? 'beforeafter' : 'random']));
    }

    /**
     * Questions of the conclusion with their answers.
     *
     * @return array[]
     */
    private function statements(): array {
        $lists = ['evidence' => grader::EVIDENCE, 'cause' => grader::CAUSE, 'reach' => grader::REACH, 'weak' => grader::WEAK];
        $statements = [];
        foreach ($lists as $name => $values) {
            $values = $this->mixed($name, $values);
            $values = $name === 'weak' ? [...$values, 'none'] : $values;
            $statements[] = [
                'name' => $name,
                'title' => $this->say("ask:$name"),
                'options' => array_map(
                    fn(string $value): array => ['value' => $value, 'title' => $this->say("$name:$value")],
                    $values
                ),
            ];
        }
        return $statements;
    }

    /**
     * A plan in one or two sentences.
     *
     * @param array $plan Plan.
     * @return string
     */
    public function sentence(array $plan): string {
        $parts = [];
        foreach (array_keys(plan::CHOICES) as $choice) {
            if (isset($plan[$choice])) {
                $parts[] = $this->say('says:' . $plan[$choice]);
            }
        }
        $names = array_column($this->definition['variables'], 'name', 'id');
        if ($plan['measured'] ?? []) {
            $list = implode(', ', array_map(static fn(string $id): string => $names[$id], $plan['measured']));
            $parts[] = self::string('says:measured', $list);
        }
        if (isset($plan['participants'])) {
            $parts[] = $this->say(plan::groups($plan) === 1 ? 'says:one' : 'says:two', ['n' => $plan['participants']]);
        }
        return implode(' ', $parts);
    }

    /**
     * Data of a study.
     *
     * @param study $study Study.
     * @param bool $download Whether to add all recorded values.
     * @return array
     */
    public function study(study $study, bool $download): array {
        $data = $study->data();
        $isbinary = $this->definition['outcome']['kind'] === 'binary';
        $sets = $data->before
            ? [[self::string('before'), $data->before], [self::string('after'), $data->outcome]]
            : [[$this->words->treated, $data->group($data->outcome, 1)], [$this->words->other, $data->group($data->outcome, 0)]];
        $groups = [];
        foreach ($sets as [$label, $values]) {
            $mean = array_sum($values) / count($values);
            $groups[] = [
                'label' => $label,
                'count' => count($values),
                'mean' => $mean,
                'text' => $isbinary
                    ? self::string('meanpercent', ['percent' => $this->number($mean, 1), 'yes' => (int)(array_sum($values) / 100),
                        'n' => count($values)])
                    : $this->say('meanvalue', ['mean' => $this->number($mean), 'n' => count($values)]),
                'values' => $isbinary ? [] : $values,
            ];
        }
        return [
            'plan' => $study->plan,
            'sentence' => $this->sentence($study->plan),
            'binary' => $isbinary,
            'axis' => $isbinary ? $this->words->outcome : $this->words->outcome . ' (' . $this->words->unit . ')',
            'groups' => $groups,
            'ends' => $isbinary ? null : $this->ends(array_merge(...array_column($groups, 'values'))),
            'table' => $this->comparison_table($study),
            'download' => $download ? $this->columns($study) : null,
        ];
    }

    /**
     * Smallest and largest value, for the ends of the axis.
     *
     * @param float[] $values Values of all people.
     * @return string[]
     */
    private function ends(array $values): array {
        $decimals = $this->definition['outcome']['decimals'];
        return [$this->number(min($values), $decimals), $this->number(max($values), $decimals)];
    }

    /**
     * Averages of the recorded variables in each group.
     *
     * @param study $study Study.
     * @return array|null Null if nothing was recorded.
     */
    private function comparison_table(study $study): ?array {
        $data = $study->data();
        $rows = [];
        foreach ($this->definition['variables'] as $variable) {
            if (!in_array($variable['id'], $study->plan['measured'], true)) {
                continue;
            }
            $values = $data->variables[$variable['id']];
            $cells = [];
            foreach ([1, 0] as $treatment) {
                $mean = tests::moments($data->group($values, $treatment))[0];
                $cells[] = $variable['kind'] === 'binary'
                    ? $this->number($mean * 100, 0) . ' %'
                    : trim($this->number($mean, $variable['decimals'] + 1) . ' ' . $variable['unit']);
            }
            $rows[] = ['name' => $variable['name'], 'cells' => $cells];
        }
        return $rows ? ['headers' => [$this->words->treated, $this->words->other], 'rows' => $rows] : null;
    }

    /**
     * All values a student may download.
     *
     * @param study $study Study.
     * @return array Headers and columns.
     */
    private function columns(study $study): array {
        $data = $study->data();
        $columns = $data->before
            ? [self::string('before') => $data->before, self::string('after') => $data->outcome]
            : [self::string('treatedcolumn') => $data->treatment, $this->words->outcome => $data->outcome];
        foreach ($this->definition['variables'] as $variable) {
            if (in_array($variable['id'], $study->plan['measured'], true)) {
                $columns[$variable['name']] = $data->variables[$variable['id']];
            }
        }
        // Spreadsheets take texts that start with these characters for formulas.
        $headers = array_map(static fn($name): string => preg_replace('/^[=+\-@\t\r]+/', '', (string)$name), array_keys($columns));
        return ['headers' => $headers, 'columns' => array_values($columns)];
    }

    /**
     * Result of a comparison.
     *
     * @param study $study Study.
     * @param array $analysis Clean analysis.
     * @param int $looks How many comparisons the student has seen.
     * @return array
     */
    public function analysis(study $study, array $analysis, int $looks): array {
        $result = $study->analyse($analysis);
        $view = ['kind' => $analysis['kind'], 'adjust' => $analysis['adjust'], 'looks' => self::string('looks', $looks)];
        if ($result === null) {
            return $view + ['message' => self::string('novariation'), 'reading' => []];
        }
        return $view + [
            'difference' => $this->say('difference', ['difference' => $this->number($result->difference)]),
            'interval' => $this->say('interval', $this->interval($result)),
            'low' => $result->low,
            'high' => $result->high,
            'estimate' => $result->difference,
            'terms' => $this->terms($result),
            'reading' => $this->reading($study, $result),
        ];
    }

    /**
     * Ends of an interval as words for language strings.
     *
     * @param result $result Result.
     * @return string[]
     */
    private function interval(result $result): array {
        return ['low' => $this->number($result->low), 'high' => $this->number($result->high),
            'difference' => $this->number($result->difference)];
    }

    /**
     * Result in technical terms.
     *
     * @param result $result Result.
     * @return string
     */
    private function terms(result $result): string {
        return self::string('terms:' . $result->test, (object)($this->interval($result) + [
            'statistic' => $this->number($result->statistic, 2),
            'df' => $this->number($result->df, $result->test === 'welch' ? 1 : 0),
            'p' => $result->p < 0.001 ? '< ' . format_float(0.001, 3) : '= ' . format_float($result->p, 3),
        ]));
    }

    /**
     * Ways of reading a result, in an order that differs between attempts.
     *
     * @param study $study Study.
     * @param result $result Result.
     * @return array[]
     */
    private function reading(study $study, result $result): array {
        $options = [];
        foreach (self::reading_order($study->seed) as $position => $name) {
            $options[] = ['value' => 'abcd'[$position], 'title' => $this->say("reading:$name", $this->interval($result)
                + ['opposite' => $this->number(-$result->difference)])];
        }
        return $options;
    }

    /**
     * Which way of reading stands at which place.
     *
     * @param string $seed Seed of the study.
     * @return string[]
     */
    public static function reading_order(string $seed): array {
        return (new rng('reading|' . $seed))->shuffle(grader::READING);
    }

    /**
     * The sentence for one way of reading.
     *
     * @param string $name Name of the way.
     * @param result $result Result.
     * @return string
     */
    public function reading_text(string $name, result $result): string {
        return $this->say("reading:$name", $this->interval($result) + ['opposite' => $this->number(-$result->difference)]);
    }

    /**
     * A comparison in words.
     *
     * @param array $analysis Clean analysis.
     * @return string
     */
    public function analysis_name(array $analysis): string {
        $names = array_column($this->definition['variables'], 'name', 'id');
        $list = implode(', ', array_map(static fn(string $id): string => $names[$id], $analysis['adjust']));
        return $this->say('kind:' . $analysis['kind']) . ($list === '' ? '' : " ($list)");
    }
}
