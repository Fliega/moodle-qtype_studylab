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

namespace qtype_studylab;

use core_external\external_api;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use qtype_studylab\local\grader;
use qtype_studylab\local\study_desk;
use qtype_studylab\local\template_library;
use qtype_studylab\local\view;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/studylab/tests/helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\study_desk::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\local\review::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\external\run_study::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\external\analyse::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab\event\study_run::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_studylab_renderer::class)]
/**
 * Tests of whole attempts in a quiz.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_studylab_question
 * @covers     \qtype_studylab\local\study_desk
 * @covers     \qtype_studylab\local\view
 * @covers     \qtype_studylab\local\review
 * @covers     \qtype_studylab\external\run_study
 * @covers     \qtype_studylab\external\analyse
 * @covers     \qtype_studylab\event\study_run
 * @covers     \qtype_studylab_renderer
 */
final class attempt_test extends \advanced_testcase {
    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Quiz. */
    private \stdClass $quiz;

    /** @var int Id of the question. */
    private int $questionid;

    /**
     * Create a quiz with one question and start an attempt as a student.
     *
     * @param string $template Test question.
     * @param array $settings Settings of the quiz.
     * @return quiz_attempt
     */
    private function start(string $template = 'bloodpressure', array $settings = []): quiz_attempt {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->student = $generator->create_and_enrol($course, 'student');
        $settings += ['course' => $course->id, 'preferredbehaviour' => 'deferredfeedback', 'grade' => 100, 'sumgrades' => 1];
        $this->quiz = $generator->create_module('quiz', $settings);
        $questions = $generator->get_plugin_generator('core_question');
        $context = \context_module::instance($this->quiz->cmid);
        $category = $questions->create_question_category(['contextid' => $context->id]);
        $this->questionid = (int)$questions->create_question('studylab', $template, ['category' => $category->id])->id;
        quiz_add_quiz_question($this->questionid, $this->quiz);
        quiz_settings::create((int)$this->quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $this->setUser($this->student);
        return $this->new_attempt(1);
    }

    /**
     * Start an attempt.
     *
     * @param int $number Number of the attempt.
     * @return quiz_attempt
     */
    private function new_attempt(int $number): quiz_attempt {
        $quizobj = quiz_settings::create((int)$this->quiz->id, (int)$this->student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, $number, false, time(), false, (int)$this->student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, $number, time());
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        return quiz_attempt::create((int)$attempt->id);
    }

    /**
     * Render the question as the page of the attempt does.
     *
     * @param quiz_attempt $attempt Attempt.
     * @param bool $reviewing Whether to show the review with everything in it.
     * @return string
     */
    private function render(quiz_attempt $attempt, bool $reviewing = false): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_context($attempt->get_context());
        $options = new \question_display_options();
        $options->readonly = $reviewing;
        $options->correctness = $options->rightanswer = $reviewing ? 1 : 0;
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        return $quba->render_question(1, $options, '1');
    }

    /**
     * Call a web service as the browser does.
     *
     * @param string $name Name without the plugin.
     * @param quiz_attempt $attempt Attempt.
     * @param array $args Other arguments; arrays become JSON.
     * @return array Response of the service.
     */
    private function ask(string $name, quiz_attempt $attempt, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function("qtype_studylab_$name", array_map(
            static fn(mixed $arg): mixed => is_array($arg) ? json_encode($arg) : $arg,
            ['usageid' => $attempt->get_uniqueid(), 'slot' => 1] + $args
        ), true);
    }

    /**
     * What a student sees after a call that works.
     *
     * @param string $name Name without the plugin.
     * @param quiz_attempt $attempt Attempt.
     * @param array $args Other arguments.
     * @return array
     */
    private function view(string $name, quiz_attempt $attempt, array $args): array {
        $response = $this->ask($name, $attempt, $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));
        return json_decode($response['data']['view'], true);
    }

    /**
     * Error code of a call that fails.
     *
     * @param string $name Name without the plugin.
     * @param quiz_attempt $attempt Attempt.
     * @param array $args Other arguments.
     * @return string
     */
    private function error(string $name, quiz_attempt $attempt, array $args): string {
        $response = $this->ask($name, $attempt, $args);
        $this->assertTrue($response['error']);
        return $response['exception']->errorcode;
    }

    /**
     * Submit an answer and finish the attempt.
     *
     * @param quiz_attempt $attempt Attempt.
     * @param array $answer Answer.
     * @return \question_attempt
     */
    private function finish(quiz_attempt $attempt, array $answer): \question_attempt {
        $attempt = quiz_attempt::create((int)$attempt->get_attemptid());
        $attempt->process_submitted_actions(time(), false, [1 => ['answer' => json_encode($answer)]]);
        $attempt = quiz_attempt::create((int)$attempt->get_attemptid());
        if (method_exists($attempt, 'process_submit')) {
            $attempt->process_submit(time(), false);
            $attempt->process_grade_submission(time());
        } else {
            $attempt->process_finish(time(), false);
        }
        return quiz_attempt::create((int)$attempt->get_attemptid())->get_question_attempt(1);
    }

    /**
     * The right conclusion for the latest study of an attempt.
     *
     * @param quiz_attempt $attempt Attempt.
     * @param array $analysis Analysis.
     * @return array Answer.
     */
    private function conclusion(quiz_attempt $attempt, array $analysis): array {
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        /** @var \qtype_studylab_question $question */
        $question = $quba->get_question(1);
        $study = $question->current_study();
        $result = $study->analyse($analysis);
        $grader = $question->grader();
        return [
            'plan' => $study->plan,
            'analysis' => $analysis,
            'reading' => 'abcd'[array_search('right', view::reading_order($study->seed), true)],
            'evidence' => $grader->right_evidence($result)[0],
            'cause' => $grader->right_cause($study->plan, $result)[0],
            'reach' => $grader->right_reach($study->plan),
            'weak' => $grader->weaknesses($study->plan)[0] ?: ['none'],
        ];
    }

    public function test_good_study_earns_full_marks_also_after_regrading(): void {
        $attempt = $this->start();
        $this->render($attempt);
        $sink = $this->redirectEvents();
        $study = $this->view('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]);
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\study_run);
        $this->assertCount(1, $events);
        $this->assertStringContainsString('ran study 1', reset($events)->get_description());
        $this->assertCount(125, $study['groups'][0]['values']);
        $this->assertSame(0, $study['runsleft']);
        $this->assertNull($study['download']);
        $analysis = ['kind' => 'adjusted', 'adjust' => ['severity']];
        $result = $this->view('analyse', $attempt, ['analysis' => $analysis]);
        $this->assertCount(4, $result['reading']);

        $qa = $this->finish($attempt, $this->conclusion($attempt, $analysis));
        $this->assertEqualsWithDelta(1.0, $qa->get_fraction(), 1e-6);
        $this->assertStringContainsString('A draw decides', $qa->get_response_summary());

        $this->setAdminUser();
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        $quba->regrade_all_questions(true);
        \question_engine::save_questions_usage_by_activity($quba);
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction(1), 1e-6);
        $this->assertCount(1, study_desk::analyses($quba->get_question_attempt(1), 1));
        $html = $this->render($attempt, true);
        $this->assertStringContainsString('In truth', $html);
        // The tablet lowers the blood pressure, so "no difference" is at the right edge and has to be written to the left.
        $this->assertStringContainsString('text-anchor="end" class="qtstl-label-zero"', $html);
        $this->assertStringContainsString('What you can conclude from your data', $html);
        $this->assertStringContainsString('qtstl-right', $html);
    }

    /**
     * Behaviours with a button to check the answer, and the mark for a wrong and then a right answer.
     *
     * @return array[]
     */
    public static function behaviours(): array {
        return [
            'second try costs the penalty' => ['interactive', 0.6666667, true],
            'the best check counts, less penalties' => ['adaptive', 0.8, false],
            'no penalty' => ['adaptivenopenalty', 1.0, false],
            'the first answer counts' => ['immediatefeedback', 0.8, false],
        ];
    }

    /**
     * The study stays the same when a student checks an answer and corrects it.
     *
     * @param string $behaviour Question behaviour.
     * @param float $mark Expected mark.
     * @param bool $tryagain Whether a button starts the next try.
     * @dataProvider behaviours
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('behaviours')]
    public function test_other_behaviours(string $behaviour, float $mark, bool $tryagain): void {
        $attempt = $this->start('bloodpressure', ['preferredbehaviour' => $behaviour]);
        $this->render($attempt);
        $this->view('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]);
        $right = $this->conclusion($attempt, ['kind' => 'adjusted', 'adjust' => ['severity']]);
        // The data differ in every attempt, so "no difference" can be the right statement.
        $isdifferent = in_array($right['evidence'], ['matters', 'unclear'], true);
        $wrong = ['evidence' => $isdifferent ? 'nodifference' : 'matters'] + $right;
        $steps = [['answer' => json_encode($wrong), '-submit' => 1]];
        if ($tryagain) {
            $steps[] = ['-tryagain' => 1];
        }
        foreach ($steps as $step) {
            quiz_attempt::create((int)$attempt->get_attemptid())->process_submitted_actions(time(), false, [1 => $step]);
            $this->assertStringContainsString('qtstl-', $this->render($attempt));
        }
        $qa = $this->finish($attempt, $right);
        $this->assertSame(125, $qa->get_question()->current_study()->plan['participants']);
        $this->assertEqualsWithDelta($mark, $qa->get_fraction(), 1e-4);
    }

    public function test_nothing_gives_the_model_away_before_the_review(): void {
        $attempt = $this->start();
        $html = html_entity_decode($this->render($attempt));
        $study = $this->view('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]);
        $result = $this->view('analyse', $attempt, ['analysis' => ['kind' => 'groups', 'adjust' => []]]);
        $secret = ['effect"', 'depends', 'causes', 'distortion', 'expectation', 'bias', 'power', 'In truth', '"right"'];
        foreach ([$html, json_encode($study), json_encode($result), html_entity_decode($this->render($attempt))] as $text) {
            foreach ($secret as $word) {
                $this->assertStringNotContainsString($word, $text);
            }
        }
    }

    public function test_a_response_cannot_change_the_study(): void {
        $attempt = $this->start();
        $this->render($attempt);
        $poor = ['plan' => ['structure' => 'ownchoice', 'sampling' => 'volunteers', 'participants' => 10]];
        $this->view('run_study', $attempt, ['answer' => $poor]);
        $this->assertSame('error:norunsleft', $this->error('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]));
        $qa = $this->finish($attempt, \qtype_studylab_test_helper::PLAN);
        $this->assertLessThan(0.05, $qa->get_fraction());
        $this->assertSame('ownchoice', $qa->get_question()->current_study()->plan['structure']);
    }

    /**
     * When the answer of the server is lost, trying again shows the same study and does not cost a second one.
     */
    public function test_a_repeated_request_gets_the_same_study(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $answer = \qtype_studylab_test_helper::PLAN + ['announced' => ['kind' => 'groups', 'adjust' => []]];
        $first = $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]);
        $again = $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]);
        $this->assertSame($first, $again);
        $this->assertSame(1, $again['runsleft']);
        // A page that knows the first study asks for another one, also with the same plan.
        $second = $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 1]);
        $this->assertSame(0, $second['runsleft']);
        $this->assertNotSame($first['groups'], $second['groups']);
        $answer['plan']['participants'] = 50;
        $this->assertSame('error:norunsleft', $this->error('run_study', $attempt, ['answer' => $answer, 'known' => 2]));
    }

    /**
     * The server tells the number of the study. A browser that missed an answer counts on from there, and its conclusion is kept.
     */
    public function test_a_page_that_is_behind_catches_up(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $announced = ['kind' => 'groups', 'adjust' => []];
        $answer = \qtype_studylab_test_helper::PLAN + ['announced' => $announced];
        // The answer to the first request gets lost, and the student changes the plan.
        $this->assertSame(1, $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0])['number']);
        $answer['plan']['participants'] = 50;
        $study = $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]);
        $this->assertSame(2, $study['number']);
        // Lost again, but this time without a change.
        $this->assertSame($study, $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]));

        $question = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid())->get_question(1);
        // No study is left. A page that knows the second one is told so, a page that does not is asked to load again.
        $answer['plan']['participants'] = 100;
        $this->assertSame('error:norunsleft', $this->error('run_study', $attempt, ['answer' => $answer, 'known' => 2]));
        $this->assertSame('error:outdated', $this->error('run_study', $attempt, ['answer' => $answer, 'known' => 1]));
        $answer['plan']['participants'] = 50;

        $conclusion = ['analysis' => $announced, 'evidence' => 'matters', 'study' => $study['number']];
        $this->assertSame('matters', $question->clean_answer(json_encode($answer + $conclusion))['evidence']);
    }

    /**
     * Another announcement is another study, also when the plan is the same.
     */
    public function test_a_changed_announcement_is_not_a_repeated_request(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $answer = \qtype_studylab_test_helper::PLAN + ['announced' => ['kind' => 'groups', 'adjust' => []]];
        $answer['plan']['measured'] = ['severity'];
        $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]);
        $answer['announced'] = ['kind' => 'adjusted', 'adjust' => ['severity']];
        $study = $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]);
        $this->assertSame([2, 0], [$study['number'], $study['runsleft']]);
    }

    /**
     * A page that shows an earlier study is told so and gets no comparison of the data it does not show.
     */
    public function test_an_outdated_page_gets_no_comparison(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $groups = ['kind' => 'groups', 'adjust' => []];
        $answer = \qtype_studylab_test_helper::PLAN + ['announced' => $groups];
        $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 0]);
        $this->view('analyse', $attempt, ['analysis' => $groups, 'known' => 1]);
        $this->view('run_study', $attempt, ['answer' => $answer, 'known' => 1]);
        $this->assertSame('error:outdated', $this->error('analyse', $attempt, ['analysis' => $groups, 'known' => 1]));
        $this->assertSame('groups', $this->view('analyse', $attempt, ['analysis' => $groups, 'known' => 2])['kind']);
        // Pages that were opened before the update do not send a number.
        $this->assertSame('groups', $this->view('analyse', $attempt, ['analysis' => $groups])['kind']);
    }

    /**
     * Lists inside of lists are dropped without a PHP warning.
     */
    public function test_nested_lists_in_a_request(): void {
        $attempt = $this->start();
        $this->render($attempt);
        $answer = \qtype_studylab_test_helper::PLAN;
        $answer['plan']['measured'] = [['severity'], 'severity', 7];
        $study = $this->view('run_study', $attempt, ['answer' => $answer]);
        $this->assertSame(['severity'], $study['plan']['measured']);
        $analysis = ['kind' => 'adjusted', 'adjust' => [['severity'], 'severity']];
        $this->assertSame(['severity'], $this->view('analyse', $attempt, ['analysis' => $analysis])['adjust']);
    }

    /**
     * A conclusion about the first study is not taken for one about the second.
     */
    public function test_a_conclusion_belongs_to_its_study(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $announced = ['kind' => 'groups', 'adjust' => []];
        $answer = \qtype_studylab_test_helper::PLAN + ['announced' => $announced];
        $this->view('run_study', $attempt, ['answer' => $answer]);
        $answer += ['analysis' => $announced, 'reading' => 'a', 'evidence' => 'matters', 'cause' => 'cause', 'reach' => 'all',
            'weak' => ['none'], 'study' => 1];
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        $this->assertTrue($quba->get_question(1)->is_complete_response(['answer' => json_encode($answer)]));
        $this->view('run_study', $attempt, ['answer' => $answer]);
        $question = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid())->get_question(1);
        $this->assertArrayNotHasKey('evidence', $question->get_answer(['answer' => json_encode($answer)]));
        $this->assertFalse($question->is_complete_response(['answer' => json_encode($answer)]));
        $this->assertTrue($question->is_complete_response(['answer' => json_encode(['study' => 2] + $answer)]));
        // Answers stored by version 1.0.0 do not name the study.
        unset($answer['study']);
        $this->assertTrue($question->is_complete_response(['answer' => json_encode($answer)]));
    }

    /**
     * Switching the announcement on later costs nobody marks who could not announce anything.
     */
    public function test_announcement_switched_on_later(): void {
        $attempt = $this->start();
        $this->render($attempt);
        $this->view('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]);
        $answer = $this->conclusion($attempt, ['kind' => 'adjusted', 'adjust' => ['severity']]);
        $question = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid())->get_question(1);
        $before = $question->grade_parts(['answer' => json_encode($answer)]);
        $question->planfirst = 1;
        $this->assertSame($before, $question->grade_parts(['answer' => json_encode($answer)]));
    }

    public function test_plan_without_a_run_earns_marks_for_the_plan_only(): void {
        $attempt = $this->start();
        $qa = $this->finish($attempt, \qtype_studylab_test_helper::PLAN + ['evidence' => 'matters', 'cause' => 'cause']);
        $weights = grader::WEIGHTS;
        $this->assertEqualsWithDelta(($weights['fair'] + $weights['people']) / 100, $qa->get_fraction(), 0.03);
    }

    public function test_plans_that_cannot_be_run(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $plan = \qtype_studylab_test_helper::PLAN;
        $this->assertSame('error:planincomplete', $this->error('run_study', $attempt, ['answer' => ['plan' => []]]));
        $this->assertSame('error:planincomplete', $this->error('run_study', $attempt, ['answer' => $plan]));
        $plan['announced'] = ['kind' => 'groups', 'adjust' => []];
        $plan['plan']['participants'] = 300;
        $this->assertSame('error:toexpensive', $this->error('run_study', $attempt, ['answer' => $plan]));
        $this->assertSame('error:noanalysis', $this->error('analyse', $attempt, ['analysis' => ['kind' => 'groups']]));
    }

    public function test_another_comparison_than_the_announced_one_counts_half(): void {
        $attempt = $this->start('announced');
        $this->render($attempt);
        $plan = \qtype_studylab_test_helper::PLAN + ['announced' => ['kind' => 'groups', 'adjust' => []]];
        $study = $this->view('run_study', $attempt, ['answer' => $plan]);
        $this->assertCount(3, $study['download']['columns']);
        $analysis = ['kind' => 'adjusted', 'adjust' => ['severity']];
        $qa = $this->finish($attempt, $this->conclusion($attempt, $analysis));
        $this->assertEqualsWithDelta(1 - grader::WEIGHTS['analysis'] / 200, $qa->get_fraction(), 1e-6);
        $this->assertStringContainsString('Announced comparison', $this->render($attempt, true));
    }

    public function test_the_latest_of_two_studies_counts(): void {
        $attempt = $this->start('smoking');
        $this->render($attempt);
        $plan = ['structure' => 'ownchoice', 'sampling' => 'volunteers', 'participants' => 20, 'measured' => ['exercise']];
        $this->assertSame(1, $this->view('run_study', $attempt, ['answer' => ['plan' => $plan]])['runsleft']);
        $plan['participants'] = 40;
        $this->assertSame(0, $this->view('run_study', $attempt, ['answer' => ['plan' => $plan]])['runsleft']);
        $qa = $this->finish($attempt, $this->conclusion($attempt, ['kind' => 'adjusted', 'adjust' => ['exercise']]));
        $this->assertSame(40, $qa->get_question()->current_study()->plan['participants']);
        $this->assertStringContainsString('smoke', $this->render($attempt, true));
    }

    public function test_percentages_and_a_new_attempt_built_on_the_last(): void {
        $attempt = $this->start('webpage', ['attemptonlast' => 1, 'attempts' => 0]);
        $this->render($attempt);
        $plan = ['structure' => 'random', 'sampling' => 'randomsample', 'participants' => 200];
        $study = $this->view('run_study', $attempt, ['answer' => ['plan' => $plan]]);
        $this->assertTrue($study['binary']);
        $this->assertStringContainsString('of 200', $study['groups'][0]['text']);
        $qa = $this->finish($attempt, $this->conclusion($attempt, ['kind' => 'groups', 'adjust' => []]));
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $attempt->get_context());
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($qa->get_question(false), 1);
        $quba->start_question_based_on($slot, $qa);
        // Seed and study are copied together, so the student sees the same data again.
        $this->assertEquals($qa->get_question()->current_study()->data(), $quba->get_question($slot)->current_study()->data());
    }

    public function test_only_the_owner_can_run_a_study_while_the_attempt_is_open(): void {
        $attempt = $this->start('bloodpressure', ['timelimit' => 600]);
        $args = ['answer' => \qtype_studylab_test_helper::PLAN];
        // The page was never shown to this user.
        $this->assertSame('error:closed', $this->error('run_study', $attempt, $args));
        $this->render($attempt);
        // Another student of the course with a session that was tampered with.
        $other = $this->getDataGenerator()->create_and_enrol(get_course($this->quiz->course), 'student');
        $this->setUser($other);
        $this->assertSame('error:closed', $this->error('run_study', $attempt, $args));
        $this->render($attempt);
        $this->assertSame('error:closed', $this->error('run_study', $attempt, $args));
        // Time is up.
        global $DB;
        $this->setUser($this->student);
        $this->render($attempt);
        $DB->set_field('quiz_attempts', 'timestart', time() - 1000, ['id' => $attempt->get_attemptid()]);
        $this->assertSame('error:closed', $this->error('run_study', $attempt, $args));
        // Finished.
        $DB->set_field('quiz_attempts', 'timestart', time(), ['id' => $attempt->get_attemptid()]);
        $this->finish($attempt, []);
        $this->assertSame('error:closed', $this->error('run_study', $attempt, $args));
    }

    public function test_number_of_comparisons_is_limited_and_repeats_are_free(): void {
        $attempt = $this->start();
        $this->render($attempt);
        $this->view('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]);
        for ($i = 0; $i < 3; $i++) {
            $view = $this->view('analyse', $attempt, ['analysis' => ['kind' => 'groups', 'adjust' => []]]);
        }
        $this->assertStringEndsWith('1', $view['looks']);
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        for ($i = 2; $i <= study_desk::MAX_ANALYSES; $i++) {
            $quba->set_question_attempt_metadata(1, "studylab_look1x$i", '{"kind":"other","adjust":[]}');
        }
        \question_engine::save_questions_usage_by_activity($quba);
        $analysis = ['kind' => 'adjusted', 'adjust' => ['severity']];
        $this->assertSame('error:manyanalyses', $this->error('analyse', $attempt, ['analysis' => $analysis]));
    }

    public function test_foreign_answers_are_cleaned(): void {
        $attempt = $this->start();
        /** @var \qtype_studylab_question $question */
        $question = $attempt->get_question_attempt(1)->get_question();
        foreach (
            [null, 'x', '[]', '{"plan": 5}', '{"plan": {"structure": ["random"], "measured": "age", "participants": "x"}}',
            '{"analysis": {"kind": []}, "weak": {"a": []}}', str_repeat('[', 9000)] as $json
        ) {
            $this->assertSame(['plan' => ['measured' => []]], $question->get_answer(['answer' => $json]));
            $this->assertFalse($question->is_gradable_response(['answer' => $json]));
            $this->assertNotSame('', $question->get_validation_error(['answer' => $json]));
        }
        $this->assertNull($question->get_question_definition_for_external_rendering(
            $attempt->get_question_attempt(1),
            new \question_display_options()
        ));
    }

    public function test_regrading_with_another_model_is_refused(): void {
        $attempt = $this->start();
        $question = $attempt->get_question_attempt(1)->get_question();
        $other = clone($question);
        $definition = json_decode($question->definition, true);
        $definition['story']['question'] = 'Is it true?';
        $text = \question_bank::make_question(\question_bank::load_question_data($this->questionid));
        $text->definition = json_encode($definition);
        $this->assertNull($question->validate_can_regrade_with_other_version($text));
        $definition['outcome']['effect'] = -9;
        $model = \question_bank::make_question(\question_bank::load_question_data($this->questionid));
        $model->definition = json_encode($definition);
        $this->assertNotNull($question->validate_can_regrade_with_other_version($model));
        $this->assertSame($question->definition, $other->definition);
    }

    /**
     * Save an answer as a page change does, and tell what the page shows afterwards.
     *
     * @param quiz_attempt $attempt Attempt.
     * @param array $answer Answer from the browser.
     * @return array With the data for the browser and the number of steps of the attempt.
     */
    private function save_and_reload(quiz_attempt $attempt, array $answer): array {
        $attempt = quiz_attempt::create((int)$attempt->get_attemptid());
        $attempt->process_submitted_actions(time(), false, [1 => ['answer' => json_encode($answer)]]);
        $this->assertSame(1, preg_match('/data-qtstl-config="([^"]*)"/', $this->render($attempt), $found));
        $config = json_decode(html_entity_decode($found[1], ENT_QUOTES), true);
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        return [$config, $quba->get_question_attempt(1)->get_num_steps()];
    }

    /**
     * An adjusted comparison without a variable is announced only half. It is kept, but no study can be run with it.
     */
    public function test_a_half_announced_comparison_is_kept(): void {
        $attempt = $this->start('announced');
        $plan = \qtype_studylab_test_helper::PLAN;
        [, $steps] = $this->save_and_reload($attempt, $plan);
        $half = $plan + ['announced' => ['kind' => 'adjusted', 'adjust' => []]];
        [$config, $after] = $this->save_and_reload($attempt, $half);
        $this->assertSame($steps + 1, $after);
        $this->assertSame($half['announced'], $config['answer']['announced']);
        // The same answer again is no news.
        $this->assertSame($after, $this->save_and_reload($attempt, $half)[1]);
        $this->assertSame('error:planincomplete', $this->error('run_study', $attempt, ['answer' => $half]));

        // Nothing can be kept equal when nothing is recorded.
        $half['plan']['measured'] = [];
        $this->assertArrayNotHasKey('announced', $this->save_and_reload($attempt, $half)[0]['answer']);
    }

    /**
     * After the run, a student may choose the adjusted comparison and leave the page before saying what to keep equal.
     */
    public function test_a_half_chosen_comparison_is_kept_with_the_conclusion(): void {
        $attempt = $this->start();
        $this->render($attempt);
        $this->view('run_study', $attempt, ['answer' => \qtype_studylab_test_helper::PLAN]);
        $half = ['kind' => 'adjusted', 'adjust' => []];
        [$config] = $this->save_and_reload($attempt, \qtype_studylab_test_helper::PLAN + ['analysis' => $half, 'study' => 1]);
        $this->assertSame($half, $config['answer']['analysis']);
        $this->assertNull($config['analysis']);

        $whole = $this->conclusion($attempt, ['kind' => 'groups', 'adjust' => []]);
        $this->assertNotNull($this->save_and_reload($attempt, $whole)[0]['analysis']);
        $changed = ['analysis' => $half] + $whole;
        [$config] = $this->save_and_reload($attempt, $changed);
        $this->assertNull($config['analysis']);
        foreach (['analysis', 'reading', 'evidence', 'cause', 'reach', 'weak'] as $name) {
            $this->assertSame($changed[$name], $config['answer'][$name], $name);
        }

        // Kept, but not finished: it earns no marks for the comparison and what follows from it.
        $question = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid())->get_question(1);
        $response = ['answer' => json_encode($changed)];
        $this->assertFalse($question->is_complete_response($response));
        $this->assertSame(['plan' => $whole['plan']], $question->get_answer($response));
        $marks = $question->grade_parts($response);
        $this->assertEquals([0, 0, 0], [$marks['analysis'], $marks['reading'], $marks['evidence']]);
        $this->assertSame('error:noanalysis', $this->error('analyse', $attempt, ['analysis' => $half]));
        $qa = $this->finish($attempt, $changed);
        $this->assertLessThan(0.7, $qa->get_fraction());
        $this->assertStringContainsString('A draw decides', $this->render($attempt, true));
    }

    /**
     * Looking at a page and going on without a choice stores nothing.
     */
    public function test_a_page_that_was_only_looked_at_stores_nothing(): void {
        $attempt = $this->start('announced');
        $this->assertSame(1, $this->save_and_reload($attempt, ['plan' => ['measured' => []]])[1]);
    }

    /**
     * An emptied answer has a line in the response history like any other, without a placeholder in it.
     */
    public function test_history_of_an_emptied_answer(): void {
        $attempt = $this->start();
        $this->save_and_reload($attempt, ['plan' => ['structure' => 'random']]);
        $attempt = quiz_attempt::create((int)$attempt->get_attemptid());
        $attempt->process_submitted_actions(time(), false, [1 => ['answer' => '']]);
        $qa = quiz_attempt::create((int)$attempt->get_attemptid())->get_question_attempt(1);
        $this->assertSame(3, $qa->get_num_steps());
        $this->assertStringContainsString('A draw decides', $qa->summarise_action($qa->get_step(1)));
        $this->assertStringNotContainsString('{$a', $qa->summarise_action($qa->get_step(2)));
    }

    /**
     * A strange character in the story must not stop an attempt: the right answer is stored as text when it starts.
     */
    public function test_attempt_with_a_control_character_in_the_story(): void {
        global $DB;
        $attempt = $this->start();
        $strange = '\\u0000p<0.05 & \\u000bWith the tablet';
        $definition = str_replace('With the tablet', $strange, template_library::json('bloodpressure'), $count);
        $this->assertSame(1, $count);
        $DB->set_field('qtype_studylab_options', 'definition', $definition, ['questionid' => $this->questionid]);
        \question_bank::notify_question_edited($this->questionid);
        $plan = \qtype_studylab_test_helper::PLAN;
        $this->finish($attempt, $plan);
        $attempt = $this->new_attempt(2);
        $this->render($attempt);
        $study = $this->view('run_study', $attempt, ['answer' => $plan]);
        $this->assertSame('p<0.05 & With the tablet', $study['groups'][0]['label']);
    }
}
