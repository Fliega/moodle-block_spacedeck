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

namespace block_spacedeck\external;

use block_spacedeck\local\card_access;
use block_spacedeck\local\deck;
use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(submit_review::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(card_access::class)]
/**
 * Tests for the rating web service.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\external\submit_review
 * @covers     \block_spacedeck\local\card_access
 */
final class submit_review_test extends \advanced_testcase {
    /**
     * A rating is recorded and the next review returned.
     *
     * @return void
     */
    public function test_submit(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id);
        $card = $deckgen->create_card(['courseid' => $course->id]);

        $this->setUser($learner);
        $result = external_api::clean_returnvalue(
            submit_review::execute_returns(),
            submit_review::execute((int)$card->id, 3, 2500)
        );
        $this->assertSame('review', $result['state']);
        $this->assertGreaterThan(time(), $result['nextdue']);
        $this->assertSame(1, $result['reps']);
        $this->assertSame(0, $result['duecount']);
        $log = $DB->get_record('block_spacedeck_logs', ['cardid' => $card->id], '*', MUST_EXIST);
        $this->assertEquals(2500, $log->responsetimems);
    }

    /**
     * A rating that is sent again, because the reply to the first one was lost, is recorded once.
     *
     * @return void
     */
    public function test_repeated(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id);
        $card = $deckgen->create_card(['courseid' => $course->id]);

        $this->setUser($learner);
        $first = submit_review::execute((int)$card->id, 3, 2500, 0);
        $again = external_api::clean_returnvalue(
            submit_review::execute_returns(),
            submit_review::execute((int)$card->id, 3, 9000, 0)
        );
        $this->assertSame($first['reps'], $again['reps']);
        $this->assertSame($first['state'], $again['state']);
        $this->assertSame($first['nextdue'], $again['nextdue']);
        $this->assertSame($first['stability'], $again['stability']);
        $this->assertEqualsWithDelta($first['scheduleddays'], $again['scheduleddays'], 0.01);
        $this->assertSame(1, $DB->count_records('block_spacedeck_logs', ['cardid' => $card->id]));

        // The next rating of the card counts, and so does one of a page that does not send the number.
        $this->assertSame(2, submit_review::execute((int)$card->id, 3, 0, 1)['reps']);
        $this->assertSame(3, submit_review::execute((int)$card->id, 3)['reps']);
        $this->assertSame(3, $DB->count_records('block_spacedeck_logs', ['cardid' => $card->id]));
    }

    /**
     * Cards a learner cannot study are refused like missing cards.
     *
     * @return void
     */
    public function test_refused_cards(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID]);
        $refused = [
            $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_QUIZ, 'ownerid' => $other->id]),
            $deckgen->create_card(['courseid' => $course->id, 'status' => deck::STATUS_PENDING]),
            $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_STUDENT]),
        ];

        $this->setUser($learner);
        foreach ($refused as $card) {
            try {
                submit_review::execute((int)$card->id, 3);
                $this->fail('Card ' . $card->id . ' must be refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_cardnotfound', $e->errorcode);
            }
        }
    }

    /**
     * Ratings outside 1 to 4 are refused.
     *
     * @return void
     */
    public function test_bad_rating(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);
        $card = $generator->get_plugin_generator('block_spacedeck')->create_card(['courseid' => $course->id]);
        $this->setUser($learner);
        $this->expectException(\invalid_parameter_exception::class);
        submit_review::execute((int)$card->id, 5);
    }

    /**
     * The phone and the computer rate a new card at the same moment: one rating counts, and nobody sees a database error.
     *
     * @return void
     */
    public function test_rated_on_two_devices_at_once(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id);
        $card = $deckgen->create_card(['courseid' => $course->id]);
        $this->setUser($learner);
        $first = submit_review::execute((int)$card->id, 4, 0, 0);

        // Both requests looked for the memory state before either had stored it.
        $real = $DB;
        $DB = new class ($real) {
            /** @var int Times the state is not found. */
            private int $blind = 2;

            /**
             * Wrap the database.
             *
             * @param \moodle_database $real Database of the test.
             */
            public function __construct(
                /** @var \moodle_database Database of the test. */
                private \moodle_database $real
            ) {
            }

            /**
             * Pass every call on, but miss the memory state the first times.
             *
             * @param string $name Method.
             * @param array $args Arguments.
             * @return mixed
             */
            public function __call(string $name, array $args) {
                if ($name === 'get_record' && $args[0] === 'block_spacedeck_state' && $this->blind-- > 0) {
                    return false;
                }
                return $this->real->$name(...$args);
            }
        };
        try {
            $second = submit_review::execute((int)$card->id, 1, 0, 0);
        } finally {
            $DB = $real;
        }
        $this->assertSame($first['nextdue'], $second['nextdue']);
        $this->assertSame(1, $second['reps']);
        $this->assertSame(1, $DB->count_records('block_spacedeck_logs', ['cardid' => $card->id]));
    }
}
