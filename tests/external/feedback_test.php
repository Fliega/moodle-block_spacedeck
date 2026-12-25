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

use block_spacedeck\event\card_flagged;
use block_spacedeck\event\card_voted;
use block_spacedeck\local\deck;
use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(flag_card::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(vote_card::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_suggestions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(card_flagged::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(card_voted::class)]
/**
 * Tests for reporting cards and voting on suggestions.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\external\flag_card
 * @covers     \block_spacedeck\external\vote_card
 * @covers     \block_spacedeck\external\get_suggestions
 * @covers     \block_spacedeck\event\card_flagged
 * @covers     \block_spacedeck\event\card_voted
 */
final class feedback_test extends \advanced_testcase {
    /**
     * A second report by the same learner updates the open one.
     *
     * @return void
     */
    public function test_flag_card(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id);
        $card = $deckgen->create_card(['courseid' => $course->id]);

        $this->setUser($learner);
        $sink = $this->redirectEvents();
        $first = external_api::clean_returnvalue(
            flag_card::execute_returns(),
            flag_card::execute((int)$card->id, 'unclear', 'What does this mean?')
        );
        $second = external_api::clean_returnvalue(
            flag_card::execute_returns(),
            flag_card::execute((int)$card->id, 'wrong')
        );
        $events = $sink->get_events();
        $sink->close();

        $this->assertFalse($first['updated']);
        $this->assertTrue($second['updated']);
        $this->assertSame($first['flagid'], $second['flagid']);
        $flag = $DB->get_record('block_spacedeck_flags', ['id' => $first['flagid']], '*', MUST_EXIST);
        $this->assertSame('wrong', $flag->reason);
        flag_card::execute((int)$card->id, 'wrong', 'Should be x<y');
        $this->assertSame('Should be x<y', $DB->get_field('block_spacedeck_flags', 'details', ['id' => $first['flagid']]));
        $this->assertCount(2, $events);
        $this->assertInstanceOf(card_flagged::class, $events[0]);

        $this->expectException(\invalid_parameter_exception::class);
        flag_card::execute((int)$card->id, 'spam');
    }

    /**
     * Votes bring a suggestion into the deck once the site threshold is reached; authors cannot vote for themselves.
     *
     * @return void
     */
    public function test_votes_and_suggestions(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('promotevotes', 2, 'block_spacedeck');
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $author = $generator->create_and_enrol($course, 'student');
        $voter1 = $generator->create_and_enrol($course, 'student');
        $voter2 = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_COLLABORATIVE]);
        $card = $deckgen->create_card([
            'courseid' => $course->id,
            'source' => deck::SOURCE_STUDENT,
            'status' => deck::STATUS_PENDING,
            'creatorid' => $author->id,
        ]);

        $this->setUser($author);
        $list = external_api::clean_returnvalue(
            get_suggestions::execute_returns(),
            get_suggestions::execute((int)$course->id)
        );
        $this->assertTrue($list['open']);
        $this->assertSame(2, $list['promotevotes']);
        $this->assertTrue($list['cards'][0]['mine']);
        try {
            vote_card::execute((int)$card->id);
            $this->fail('Authors must not vote for their own card.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_ownvote', $e->errorcode);
        }

        $this->setUser($voter1);
        $result = vote_card::execute((int)$card->id);
        $this->assertSame(1, $result['votes']);
        $this->assertSame(deck::STATUS_PENDING, $result['status']);
        $again = vote_card::execute((int)$card->id);
        $this->assertSame(1, $again['votes']);
        $list = get_suggestions::execute((int)$course->id);
        $this->assertTrue($list['cards'][0]['voted']);
        $this->assertFalse($list['cards'][0]['mine']);

        $this->setUser($voter2);
        $sink = $this->redirectEvents();
        $result = vote_card::execute((int)$card->id);
        $events = $sink->get_events();
        $sink->close();
        $this->assertSame(2, $result['votes']);
        $this->assertSame(deck::STATUS_ACTIVE, $result['status']);
        $this->assertSame(deck::STATUS_ACTIVE, $DB->get_field('block_spacedeck_cards', 'status', ['id' => $card->id]));
        $this->assertInstanceOf(card_voted::class, $events[0]);
        $this->assertTrue($events[0]->other['promoted']);

        $result = vote_card::execute((int)$card->id, false);
        $this->assertFalse($result['voted']);
        $this->assertSame(1, $result['votes']);
        $this->assertSame(deck::STATUS_ACTIVE, $result['status']);
    }

    /**
     * Votes are refused on teacher cards and when the deck does not take learner cards.
     *
     * @return void
     */
    public function test_vote_refused(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID]);
        $card = $deckgen->create_card(['courseid' => $course->id]);
        $this->setUser($learner);
        $this->assertFalse(get_suggestions::execute((int)$course->id)['open']);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_cardnotfound', 'block_spacedeck'));
        vote_card::execute((int)$card->id);
    }

    /**
     * Suggestions, which show answers, are not listed while the deck is paused.
     *
     * @return void
     */
    public function test_no_suggestions_while_paused(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $learner = $generator->create_user();
        $count = [];
        foreach ([0, 1] as $paused) {
            $course = $generator->create_course();
            $generator->enrol_user($learner->id, $course->id, 'student');
            $deckgen->create_course_deck((int)$course->id, [
                'deckmode' => deck::MODE_COLLABORATIVE,
                'freezenow' => $paused,
            ]);
            $deckgen->create_card([
                'courseid' => $course->id,
                'source' => deck::SOURCE_STUDENT,
                'status' => deck::STATUS_PENDING,
            ]);
            $this->setUser($learner);
            $count[$paused] = count(external_api::clean_returnvalue(
                get_suggestions::execute_returns(),
                get_suggestions::execute((int)$course->id)
            )['cards']);
        }
        $this->assertSame([0 => 1, 1 => 0], $count);
    }

    /**
     * Votes bring only a waiting suggestion into the deck, never one a teacher has hidden.
     *
     * @return void
     */
    public function test_promotion_respects_teacher_decision(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $record = ['courseid' => $course->id, 'source' => deck::SOURCE_STUDENT];
        $hidden = $deckgen->create_card($record + ['status' => deck::STATUS_HIDDEN]);
        $waiting = $deckgen->create_card($record + ['status' => deck::STATUS_PENDING]);

        $this->assertFalse(deck::promote_suggestion((int)$hidden->id, time()));
        $this->assertSame(deck::STATUS_HIDDEN, $DB->get_field('block_spacedeck_cards', 'status', ['id' => $hidden->id]));
        $this->assertTrue(deck::promote_suggestion((int)$waiting->id, time()));
        $this->assertSame(deck::STATUS_ACTIVE, $DB->get_field('block_spacedeck_cards', 'status', ['id' => $waiting->id]));
    }
}
