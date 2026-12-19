<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace block_spacedeck\ingestion;

use block_spacedeck\local\deck;
use block_spacedeck\scheduler\fsrs_engine;
use block_spacedeck\task\extract_attempt;
use context_course;
use mod_quiz\question\display_options;
use stdClass;

/**
 * Tests for building cards from missed quiz questions.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\ingestion\quiz_extractor
 * @covers     \block_spacedeck\observer\quiz_observer
 */
#[\PHPUnit\Framework\Attributes\CoversClass(quiz_extractor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_spacedeck\observer\quiz_observer::class)]
final class quiz_extractor_test extends \advanced_testcase {
    /**
     * Load the quiz library.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
    }

    /**
     * Course with a SpaceDeck block, a learner and a one-question true/false quiz.
     *
     * @param array $quizsettings Quiz settings to override.
     * @param bool $withblock Whether to add the block to the course.
     * @return array [course, learner, quiz]
     */
    private function create_setup(array $quizsettings = [], bool $withblock = true): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        if ($withblock) {
            $generator->create_block('spacedeck', [
                'parentcontextid' => context_course::instance($course->id)->id,
                'pagetypepattern' => 'course-view-*',
                'configdata' => base64_encode(serialize((object)['deckmode' => deck::MODE_HYBRID])),
            ]);
        }
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'sumgrades' => 1] + $quizsettings);
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category();
        $question = $questions->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        return [$course, $learner, $quiz];
    }

    /**
     * Make and submit an attempt.
     *
     * @param stdClass $quiz Quiz.
     * @param stdClass $learner Learner.
     * @param string $answer True or False; the right answer is True.
     * @return int Attempt id.
     */
    private function attempt(stdClass $quiz, stdClass $learner, string $answer): int {
        $this->setUser($learner);
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $quizgenerator->create_attempt($quiz->id, $learner->id);
        $quizgenerator->submit_responses($attempt->id, [1 => $answer], false, true);
        $this->setAdminUser();
        return (int)$attempt->id;
    }

    /**
     * A missed question becomes an active personal card when the review already shows the right answer.
     *
     * @return void
     */
    public function test_missed_question_creates_card(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $quiz] = $this->create_setup();
        $attemptid = $this->attempt($quiz, $learner, 'False');

        $sink = $this->redirectEvents();
        $this->assertSame(1, quiz_extractor::process_attempt($attemptid));
        $events = $sink->get_events();
        $sink->close();

        $card = $DB->get_record('block_spacedeck_cards', ['courseid' => $course->id], '*', MUST_EXIST);
        $this->assertSame(deck::SOURCE_QUIZ, $card->source);
        $this->assertSame(deck::STATUS_ACTIVE, $card->status);
        $this->assertEquals($learner->id, $card->ownerid);
        $this->assertEquals($attemptid, $card->attemptid);
        $this->assertStringContainsString('True', $card->backhtml);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\block_spacedeck\event\card_created::class, $events[0]);
        $this->assertEquals($learner->id, $events[0]->relateduserid);
    }

    /**
     * Submitting the quiz queues the extraction task.
     *
     * @return void
     */
    public function test_submission_queues_extraction(): void {
        $this->resetAfterTest();
        // Observers that wait for the end of a transaction only run when the test is not wrapped in one.
        $this->preventResetByRollback();
        [, $learner, $quiz] = $this->create_setup();
        $this->attempt($quiz, $learner, 'False');
        $tasks = \core\task\manager::get_adhoc_tasks(extract_attempt::class);
        $this->assertNotEmpty($tasks);
    }

    /**
     * A right answer, or a course without the block, gives no card.
     *
     * @return void
     */
    public function test_no_card_without_miss_or_block(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $quiz] = $this->create_setup();
        $this->assertSame(0, quiz_extractor::process_attempt($this->attempt($quiz, $learner, 'True')));
        $this->assertSame(0, $DB->count_records('block_spacedeck_cards', ['courseid' => $course->id]));

        [$other, $learner2, $quiz2] = $this->create_setup([], false);
        $this->assertSame(0, quiz_extractor::process_attempt($this->attempt($quiz2, $learner2, 'False')));
        $this->assertSame(0, $DB->count_records('block_spacedeck_cards', ['courseid' => $other->id]));
    }

    /**
     * Cards stay pending until the quiz review shows the right answer, then the maintenance run releases them.
     *
     * @return void
     */
    public function test_card_waits_for_review_release(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $quiz] = $this->create_setup(['timeclose' => time() + DAYSECS]);
        $DB->set_field('quiz', 'reviewrightanswer', display_options::AFTER_CLOSE, ['id' => $quiz->id]);
        quiz_extractor::process_attempt($this->attempt($quiz, $learner, 'False'));
        $card = $DB->get_record('block_spacedeck_cards', ['courseid' => $course->id], '*', MUST_EXIST);
        $this->assertSame(deck::STATUS_PENDING, $card->status);
        $this->assertSame(0, quiz_extractor::release_pending_cards());

        $DB->set_field('quiz', 'timeclose', time() - 1, ['id' => $quiz->id]);
        $this->assertSame(1, quiz_extractor::release_pending_cards());
        $this->assertSame(deck::STATUS_ACTIVE, $DB->get_field('block_spacedeck_cards', 'status', ['id' => $card->id]));
    }

    /**
     * Missing the same question again keeps one card and counts a lapse of what was learned.
     *
     * @return void
     */
    public function test_second_miss_lapses_existing_card(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $learner, $quiz] = $this->create_setup();
        quiz_extractor::process_attempt($this->attempt($quiz, $learner, 'False'));
        $card = $DB->get_record('block_spacedeck_cards', ['courseid' => $course->id], '*', MUST_EXIST);

        $DB->insert_record('block_spacedeck_state', (object)[
            'userid' => $learner->id,
            'cardid' => $card->id,
            'difficulty' => 5,
            'stability' => 10,
            'retrievability' => 0.9,
            'reps' => 3,
            'lapses' => 0,
            'state' => fsrs_engine::STATE_REVIEW,
            'lastreview' => time() - 5 * DAYSECS,
            'nextdue' => time() + 5 * DAYSECS,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $second = $this->attempt($quiz, $learner, 'False');
        quiz_extractor::process_attempt($second);

        $this->assertSame(1, $DB->count_records('block_spacedeck_cards', ['courseid' => $course->id]));
        $this->assertEquals($second, $DB->get_field('block_spacedeck_cards', 'attemptid', ['id' => $card->id]));
        $state = $DB->get_record('block_spacedeck_state', ['cardid' => $card->id], '*', MUST_EXIST);
        $this->assertSame(fsrs_engine::STATE_RELEARNING, $state->state);
        $this->assertEquals(1, $state->lapses);
        $this->assertLessThan(10, (float)$state->stability);
    }
}
