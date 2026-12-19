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

namespace block_spacedeck\scheduler;

use block_spacedeck\event\card_reviewed;
use block_spacedeck\local\deck;

/**
 * Tests for recording ratings.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\scheduler\review_service
 * @covers     \block_spacedeck\event\card_reviewed
 */
#[\PHPUnit\Framework\Attributes\CoversClass(review_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(card_reviewed::class)]
final class review_service_test extends \advanced_testcase {
    /**
     * A rating creates the memory state, writes the log and triggers the event; a second rating updates the state.
     *
     * @return void
     */
    public function test_record(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $card = (object)[
            'courseid' => $course->id,
            'source' => deck::SOURCE_CURATED,
            'creatorid' => 2,
            'fronthtml' => 'Front',
            'backhtml' => 'Back',
            'status' => deck::STATUS_ACTIVE,
        ];
        $card->id = $DB->insert_record('block_spacedeck_cards', $card);
        $config = deck::resolve_config(null);
        $now = time();

        $sink = $this->redirectEvents();
        $first = review_service::record($card, (int)$learner->id, fsrs_engine::RATING_GOOD, 4200, $now, $config);
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame(fsrs_engine::STATE_REVIEW, $first->state);
        $state = $DB->get_record('block_spacedeck_state', ['userid' => $learner->id, 'cardid' => $card->id], '*', MUST_EXIST);
        $this->assertEquals($first->nextdue, $state->nextdue);
        $log = $DB->get_record('block_spacedeck_logs', ['userid' => $learner->id], '*', MUST_EXIST);
        $this->assertEquals(3, $log->rating);
        $this->assertSame(fsrs_engine::STATE_NEW, $log->state);
        $this->assertEquals(4200, $log->responsetimems);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(card_reviewed::class, $events[0]);
        $this->assertEquals($learner->id, $events[0]->relateduserid);

        $second = review_service::record($card, (int)$learner->id, fsrs_engine::RATING_EASY, 900, $first->nextdue, $config);
        $this->assertSame(1, $DB->count_records('block_spacedeck_state', ['userid' => $learner->id]));
        $this->assertSame(2, $DB->count_records('block_spacedeck_logs', ['userid' => $learner->id]));
        $this->assertSame(2, $second->reps);
    }

    /**
     * Ratings are refused while the deck is paused.
     *
     * @return void
     */
    public function test_record_refused_when_paused(): void {
        $this->resetAfterTest();
        $card = (object)['id' => 1, 'courseid' => SITEID];
        $config = deck::resolve_config((object)['freezenow' => 1]);
        $this->expectException(\moodle_exception::class);
        review_service::record($card, 2, fsrs_engine::RATING_GOOD, 0, time(), $config);
    }
}
