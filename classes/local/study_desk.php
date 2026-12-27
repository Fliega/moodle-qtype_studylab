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

use mod_quiz\quiz_attempt;
use qtype_studylab\event\study_run;
use qtype_studylab\local\engine\simulator;

/**
 * Runs studies for students and remembers them.
 *
 * Runs and comparisons are metadata variables in the first step of the question attempt, one variable each. A response cannot
 * change them; they survive regrading and are part of backups and of the privacy export of the question engine.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study_desk {
    /** @var string Start of the names of the metadata variables. */
    private const PREFIX = 'studylab_';

    /** @var int Seconds to wait for another request of the same attempt. */
    private const TIMEOUT = 10;

    /** @var int Most studies in an attempt. */
    public const MAX_RUNS = 3;

    /** @var int Most different comparisons with a study. */
    public const MAX_ANALYSES = 30;

    /**
     * Let the current user run studies in an attempt.
     *
     * The question engine does not know who may answer a question; the activity decides that when it shows the question.
     * So the renderer calls this when the activity shows a question that can be answered.
     *
     * @param \question_attempt $qa Attempt.
     */
    public static function open(\question_attempt $qa): void {
        global $SESSION;
        $open = $SESSION->qtype_studylab_open ?? [];
        $open[$qa->get_usage_id() . '/' . $qa->get_slot()] = true;
        $SESSION->qtype_studylab_open = $open;
    }

    /**
     * Studies of an attempt.
     *
     * @param \question_attempt_step $firststep First step of the attempt.
     * @return array[] For each study, plan, announced and version.
     */
    public static function runs(\question_attempt_step $firststep): array {
        $runs = [];
        for ($i = 1; $i <= self::MAX_RUNS && $firststep->has_metadata_var(self::PREFIX . 'run' . $i); $i++) {
            $run = json_decode((string)$firststep->get_metadata_var(self::PREFIX . 'run' . $i), true);
            if (is_array($run) && is_array($run['plan'] ?? null)) {
                $runs[$i] = $run;
            }
        }
        return $runs;
    }

    /**
     * Comparisons a student looked at, for the latest study.
     *
     * @param \question_attempt $qa Attempt.
     * @param int $run Number of the study.
     * @return array[] Clean analyses, oldest first.
     */
    public static function analyses(\question_attempt $qa, int $run): array {
        $found = [];
        for ($i = 1; $i <= self::MAX_ANALYSES; $i++) {
            $value = $qa->get_metadata(self::PREFIX . "look{$run}x{$i}");
            if ($value === null) {
                break;
            }
            $found[] = json_decode((string)$value, true);
        }
        return $found;
    }

    /**
     * Run the study a student planned.
     *
     * @param int $usageid Id of the question usage.
     * @param int $slot Slot of the question.
     * @param array $raw Answer from the browser with plan and announced.
     * @param int|null $known Number of studies the browser knows.
     * @return array What the student sees.
     * @throws \moodle_exception If the study cannot be run.
     */
    public static function run(int $usageid, int $slot, array $raw, ?int $known = null): array {
        return self::locked($usageid, $slot, static function (\question_usage_by_activity $quba) use ($slot, $raw, $known): array {
            $qa = $quba->get_question_attempt($slot);
            /** @var \qtype_studylab_question $question */
            $question = $qa->get_question();
            $definition = $question->get_definition();
            $runs = self::runs($qa->get_step(0));
            $number = count($runs) + 1;
            $view = new view($definition);
            $isknown = $known === null || $known >= count($runs);
            $answer = $question->clean_answer(json_encode($raw));
            $last = $runs[$number - 1] ?? ['plan' => null];
            $issame = $answer['plan'] == $last['plan'] && ($answer['announced'] ?? null) == ($last['announced'] ?? null);
            if (!$isknown && $issame) {
                // The study was run, but the answer did not reach the browser. It must not cost the student a second one.
                return $view->study($question->current_study(), (bool)$question->allowdownload)
                    + ['runsleft' => $question->runs - $number + 1, 'number' => $number - 1];
            }
            if ($number > $question->runs) {
                // A page that does not know the last study has to be loaded again to show it.
                throw new \moodle_exception($isknown ? 'error:norunsleft' : 'error:outdated', 'qtype_studylab');
            }
            $plan = $answer['plan'];
            if (plan::missing($definition, $plan) !== null || ($question->planfirst && empty($answer['announced']))) {
                throw new \moodle_exception('error:planincomplete', 'qtype_studylab');
            }
            if (plan::cost($definition, $plan) > $definition['budget']) {
                throw new \moodle_exception('error:toexpensive', 'qtype_studylab');
            }
            $run = ['plan' => $plan, 'version' => simulator::VERSION, 'time' => time()];
            $run += $question->planfirst ? ['announced' => $answer['announced']] : [];
            $quba->set_question_attempt_metadata($slot, self::PREFIX . 'run' . $number, json_encode($run));
            \question_engine::save_questions_usage_by_activity($quba);
            study_run::from_attempt($qa, $quba->get_owning_context(), $number)->trigger();
            return $view->study($question->study($plan, $number), (bool)$question->allowdownload)
                + ['runsleft' => $question->runs - $number, 'number' => $number];
        });
    }

    /**
     * Do a comparison with the latest study.
     *
     * @param int $usageid Id of the question usage.
     * @param int $slot Slot of the question.
     * @param array $raw Analysis from the browser.
     * @param int|null $known Number of the study the browser shows.
     * @return array What the student sees.
     * @throws \moodle_exception If this is not possible.
     */
    public static function analyse(int $usageid, int $slot, array $raw, ?int $known = null): array {
        return self::locked($usageid, $slot, static function (\question_usage_by_activity $quba) use ($slot, $raw, $known): array {
            $qa = $quba->get_question_attempt($slot);
            /** @var \qtype_studylab_question $question */
            $question = $qa->get_question();
            $runs = self::runs($qa->get_step(0));
            $number = count($runs);
            if ($known !== null && $known !== $number) {
                // Another study was run in a second tab. The page shows data that no longer count.
                throw new \moodle_exception('error:outdated', 'qtype_studylab');
            }
            $analysis = $runs ? analysis::clean($runs[$number]['plan'], $raw) : null;
            if ($analysis === null) {
                throw new \moodle_exception('error:noanalysis', 'qtype_studylab');
            }
            $looks = self::analyses($qa, $number);
            if (!in_array($analysis, $looks, true)) {
                if (count($looks) >= self::MAX_ANALYSES) {
                    throw new \moodle_exception('error:manyanalyses', 'qtype_studylab');
                }
                $name = self::PREFIX . "look{$number}x" . (count($looks) + 1);
                $quba->set_question_attempt_metadata($slot, $name, json_encode($analysis));
                \question_engine::save_questions_usage_by_activity($quba);
                $looks[] = $analysis;
            }
            $study = $question->study($runs[$number]['plan'], $number);
            return (new view($question->get_definition()))->analysis($study, $analysis, count($looks));
        });
    }

    /**
     * Do something with an attempt that is open for the current user, one request at a time.
     *
     * @param int $usageid Id of the question usage.
     * @param int $slot Slot of the question.
     * @param callable $action Gets the question usage.
     * @return array Result of the action.
     * @throws \moodle_exception If the user cannot work on this attempt now.
     */
    private static function locked(int $usageid, int $slot, callable $action): array {
        global $CFG, $SESSION;
        require_once($CFG->dirroot . '/question/engine/lib.php');
        if (empty($SESSION->qtype_studylab_open[$usageid . '/' . $slot])) {
            throw new \moodle_exception('error:closed', 'qtype_studylab');
        }
        $lock = \core\lock\lock_config::get_lock_factory('qtype_studylab')->get_lock("attempt_{$usageid}_{$slot}", self::TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $quba = \question_engine::load_questions_usage_by_activity($usageid);
            $qa = $quba->get_question_attempt($slot);
            $isours = $qa->get_question() instanceof \qtype_studylab_question;
            if (!$isours || !$qa->get_state()->is_active() || !self::is_activity_open($quba, $slot)) {
                throw new \moodle_exception('error:closed', 'qtype_studylab');
            }
            return $action($quba);
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether the activity still accepts answers from the current user.
     *
     * A page that is still open could belong to an attempt that was closed in the meantime. Quizzes finish the questions
     * only when an attempt is submitted, so an overdue or abandoned attempt still has active ones. In a quiz with sequential
     * navigation a student cannot go back to an earlier page. As for answers, a preview has no time limit.
     *
     * @param \question_usage_by_activity $quba Question usage.
     * @param int $slot Slot of the question.
     * @return bool
     */
    private static function is_activity_open(\question_usage_by_activity $quba, int $slot): bool {
        global $USER;
        if ($quba->get_owning_component() !== 'mod_quiz') {
            return true;
        }
        $attempt = quiz_attempt::create_from_usage_id($quba->get_id());
        if ((int)$attempt->get_userid() !== (int)$USER->id || $attempt->get_state() !== quiz_attempt::IN_PROGRESS) {
            return false;
        }
        if (!$attempt->is_preview_user() && !$attempt->has_capability('mod/quiz:attempt')) {
            return false;
        }
        $due = $attempt->is_preview() ? false : $attempt->get_due_date();
        return ($due === false || time() <= $due) && $attempt->check_page_access((int)$attempt->get_question_page($slot));
    }
}
