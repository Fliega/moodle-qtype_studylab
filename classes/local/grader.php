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

use qtype_studylab\local\engine\distribution;
use qtype_studylab\local\stats\result;

/**
 * Marks a study: the plan against the best plan the budget allows, the conclusion against the student's own data.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grader {
    /** @var int[] Parts with their usual weights. */
    public const WEIGHTS = [
        'fair' => 30, 'people' => 15, 'analysis' => 10, 'reading' => 10, 'evidence' => 20, 'cause' => 5, 'reach' => 5, 'weak' => 5,
    ];

    /** @var string[] Statements about the evidence. */
    public const EVIDENCE = ['matters', 'unclear', 'small', 'nodifference', 'cannottell'];

    /** @var string[] Statements about the cause. */
    public const CAUSE = ['cause', 'link', 'none'];

    /** @var string[] Statements about the people the result applies to. */
    public const REACH = ['all', 'similar'];

    /** @var string[] Weaknesses of a study. */
    public const WEAK = ['choice', 'time', 'expect', 'volunteers', 'few'];

    /** @var string[] Ways of reading the result; the first one is right. */
    public const READING = ['right', 'people', 'exact', 'opposite'];

    /**
     * Create a grader.
     *
     * @param array $definition Definition.
     * @param array $reference Results of all plans.
     */
    public function __construct(
        /** @var array Definition. */
        private readonly array $definition,
        /** @var array Results of all plans. */
        private readonly array $reference
    ) {
    }

    /**
     * Weights of the parts of a question.
     *
     * @param string|null $json JSON with weights by part; the usual ones if there is nothing usable.
     * @return int[]
     */
    public static function weights(?string $json): array {
        $raw = json_decode((string)$json, true);
        $weights = [];
        foreach (self::WEIGHTS as $name => $default) {
            $weights[$name] = is_numeric($raw[$name] ?? null) ? max(0, min(100, (int)$raw[$name])) : $default;
        }
        return array_sum($weights) > 0 ? $weights : self::WEIGHTS;
    }

    /**
     * How fair a comparison is.
     *
     * @param float $bias Average error of the comparison.
     * @return float 1 if the error does not matter, 0 if it is as large as a difference that matters.
     */
    private function fairness(float $bias): float {
        $share = abs($bias) / $this->definition['outcome']['relevant'];
        return max(0.0, min(1.0, (1 - $share) / 0.85));
    }

    /**
     * Probability of finding a difference that just matters.
     *
     * @param float $error Standard error for one person per group.
     * @param int $people People per group.
     * @return float
     */
    private function power(float $error, int $people): float {
        $distance = $this->definition['outcome']['relevant'] / $error * sqrt($people);
        return distribution::normal_cdf($distance - 1.96) + distribution::normal_cdf(-$distance - 1.96);
    }

    /**
     * The least misleading comparison a plan allows.
     *
     * @param array $plan Plan.
     * @return array Adjusted variables separated by commas, fairness, power.
     */
    private function best_comparison(array $plan): array {
        $best = ['', -1.0, 0.0];
        foreach ($this->reference['plans'][plan::key($plan)] as $adjust => [$bias, $error]) {
            $ids = $adjust === '' ? [] : explode(',', (string)$adjust);
            if (array_diff($ids, $plan['measured'])) {
                continue;
            }
            $candidate = [(string)$adjust, $this->fairness($bias), $this->power($error, $plan['participants'])];
            if ([$candidate[1], $candidate[2]] > [$best[1], $best[2]]) {
                $best = $candidate;
            }
        }
        return $best;
    }

    /**
     * Marks for a plan before they are compared with the best plan.
     *
     * More people do not help an unfair comparison: they only make the wrong result look certain.
     *
     * @param array $plan Complete plan.
     * @return float[] Fairness, and people as a share of what is enough.
     */
    public function plan_quality(array $plan): array {
        [, $fair, $power] = $this->best_comparison($plan);
        return [$fair, $fair * max(0.0, min(1.0, ($power - 0.05) / 0.75))];
    }

    /**
     * The best plan the budget allows, with the comparison that suits it.
     *
     * @return array With plan, analysis, fair and people.
     */
    public function best_plan(): array {
        $limits = $this->definition['participants'];
        $measurable = plan::measurable($this->definition);
        $best = null;
        foreach (plan::all($this->definition) as $plan) {
            $sets = plan::groups($plan) === 1 ? 1 : 2 ** count($measurable);
            for ($set = 0; $set < $sets; $set++) {
                $plan['measured'] = array_values(array_filter(
                    $measurable,
                    static fn(int $i): bool => (bool)($set & (1 << $i)),
                    ARRAY_FILTER_USE_KEY
                ));
                $left = $this->definition['budget'] - plan::fixed_cost($this->definition, $plan);
                $people = $limits['price'] > 0 ? intdiv($left, $limits['price'] * plan::groups($plan)) : $limits['max'];
                if ($left < 0 || $people < $limits['min']) {
                    continue;
                }
                $plan['participants'] = min($people, $limits['max']);
                [$fair, $enough] = $this->plan_quality($plan);
                $score = self::WEIGHTS['fair'] * $fair + self::WEIGHTS['people'] * $enough;
                if ($best === null || $score > $best['score'] + 1e-9) {
                    $best = ['plan' => $plan, 'fair' => $fair, 'people' => $enough, 'score' => $score];
                }
            }
        }
        if ($best !== null) {
            $adjust = array_filter(explode(',', $this->best_comparison($best['plan'])[0]));
            $kind = plan::groups($best['plan']) === 1 ? 'change' : ($adjust ? 'adjusted' : 'groups');
            $best['analysis'] = ['kind' => $kind, 'adjust' => array_values($adjust)];
        }
        return $best ?? [];
    }

    /**
     * Marks for a plan.
     *
     * @param array $plan Complete plan.
     * @return float[] Fraction for fair and people.
     */
    public function grade_plan(array $plan): array {
        [$fair, $people] = $this->plan_quality($plan);
        $best = $this->best_plan();
        return [
            'fair' => min(1.0, $fair / max(0.01, $best['fair'] ?? 1)),
            'people' => min(1.0, $people / max(0.01, $best['people'] ?? 1)),
        ];
    }

    /**
     * Marks for the choice of the comparison.
     *
     * @param array $plan Plan of the study.
     * @param array $analysis Clean analysis.
     * @return float
     */
    public function grade_analysis(array $plan, array $analysis): float {
        if ($analysis['kind'] === 'strangers') {
            return 0.0;
        }
        $results = $this->reference['plans'][plan::key($plan)];
        $adjust = implode(',', array_values(array_intersect(plan::measurable($this->definition), $analysis['adjust'])));
        $best = $this->best_comparison($plan)[1];
        // Where every comparison misleads, there is no better one to choose.
        return $best <= 0 ? 1.0 : min(1.0, $this->fairness($results[$adjust][0] ?? INF) / $best);
    }

    /**
     * Statements about the evidence that fit a result.
     *
     * @param result $result Result.
     * @return string[] One, or two if an end of the interval cannot be told from a limit after rounding.
     */
    public function right_evidence(result $result): array {
        $half = 0.5 * 10 ** -self::result_decimals($this->definition);
        $fits = [];
        foreach ([[0, 0], [-$half, -$half], [-$half, $half], [$half, -$half], [$half, $half]] as [$a, $b]) {
            $fits[] = self::statement($result->low + $a, $result->high + $b, (float)$this->definition['outcome']['relevant']);
        }
        return array_values(array_unique($fits));
    }

    /**
     * The statement that fits an interval.
     *
     * @param float $low Lower end.
     * @param float $high Upper end.
     * @param float $relevant Smallest difference that matters.
     * @return string
     */
    private static function statement(float $low, float $high, float $relevant): string {
        if ($high < 0) {
            [$low, $high] = [-$high, -$low];
        }
        if ($low > 0) {
            return $low >= $relevant ? 'matters' : ($high >= $relevant ? 'unclear' : 'small');
        }
        return $low > -$relevant && $high < $relevant ? 'nodifference' : 'cannottell';
    }

    /**
     * Decimals of results: one more than the data have.
     *
     * @param array $definition Definition.
     * @return int
     */
    public static function result_decimals(array $definition): int {
        return $definition['outcome']['kind'] === 'binary' ? 1 : $definition['outcome']['decimals'] + 1;
    }

    /**
     * Statements about the cause that fit a study.
     *
     * @param array $plan Plan.
     * @param result $result Result.
     * @return string[]
     */
    public function right_cause(array $plan, result $result): array {
        $israndom = $plan['structure'] === 'random';
        if (array_intersect(['nodifference', 'cannottell'], $this->right_evidence($result))) {
            return $israndom ? ['none'] : ['none', 'link'];
        }
        if (!$israndom) {
            return ['link'];
        }
        // Everybody knew who got what: the treatment or the knowledge of it made the difference.
        return in_array('expect', $this->weaknesses($plan)[0], true) ? ['cause', 'link'] : ['cause'];
    }

    /**
     * Weaknesses of a plan.
     *
     * @param array $plan Complete plan.
     * @return array[] Weaknesses it has, and those that can be argued either way.
     */
    public function weaknesses(array $plan): array {
        $power = $this->best_comparison($plan)[2];
        $distortion = $this->definition['distortion'];
        $isopen = ($plan['blinding'] ?? 'open') !== 'both';
        $has = [
            'choice' => $plan['structure'] === 'ownchoice',
            'time' => $plan['structure'] === 'beforeafter',
            'expect' => $isopen && ($distortion['expectation'] || $distortion['observer']),
            'volunteers' => $plan['sampling'] === 'volunteers',
            'few' => $power < 0.75,
        ];
        $open = [
            'expect' => $isopen && !$distortion['expectation'] && !$distortion['observer'],
            'few' => $power >= 0.75 && $power < 0.85,
        ];
        return [array_keys(array_filter($has)), array_keys(array_filter($open))];
    }

    /**
     * Marks for the weaknesses a student named.
     *
     * @param array $plan Plan.
     * @param string[] $named Weaknesses, or "none" alone.
     * @return float
     */
    public function grade_weaknesses(array $plan, array $named): float {
        [$has, $open] = $this->weaknesses($plan);
        $named = array_diff($named, $open);
        if (!$has) {
            return array_diff($named, ['none']) ? 0.0 : 1.0;
        }
        $right = count(array_intersect($named, $has));
        return max(0.0, ($right - count(array_diff($named, $has))) / count($has));
    }

    /**
     * Marks for a whole answer.
     *
     * @param array $plan Complete plan that was run, or that the student meant to run.
     * @param array $answer Clean answer.
     * @param result|null $result Result of the student's comparison.
     * @return array<string, float> Fraction by part.
     */
    public function grade(array $plan, array $answer, ?result $result): array {
        $marks = array_fill_keys(array_keys(self::WEIGHTS), 0.0);
        $marks = array_merge($marks, $this->grade_plan($plan));
        if ($result === null) {
            return $marks;
        }
        $marks['analysis'] = $this->grade_analysis($plan, $answer['analysis']);
        $marks['reading'] = ($answer['reading'] ?? '') === self::READING[0] ? 1.0 : 0.0;
        $marks['evidence'] = in_array($answer['evidence'] ?? '', $this->right_evidence($result), true) ? 1.0 : 0.0;
        $marks['cause'] = in_array($answer['cause'] ?? '', $this->right_cause($plan, $result), true) ? 1.0 : 0.0;
        $marks['reach'] = ($answer['reach'] ?? '') === $this->right_reach($plan) ? 1.0 : 0.0;
        $marks['weak'] = empty($answer['weak']) ? 0.0 : $this->grade_weaknesses($plan, $answer['weak']);
        return $marks;
    }

    /**
     * Whom a result applies to.
     *
     * @param array $plan Plan.
     * @return string
     */
    public function right_reach(array $plan): string {
        return $plan['sampling'] === 'randomsample' ? 'all' : 'similar';
    }
}
