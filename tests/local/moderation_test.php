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

namespace block_spacedeck\local;

use block_spacedeck\event\card_deleted;
use block_spacedeck\event\card_updated;
use moodle_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(moderation::class)]
/**
 * Tests for teacher moderation of the course deck.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\local\moderation
 */
final class moderation_test extends \advanced_testcase {
    /**
     * Approving, hiding and showing change the status and log an event.
     *
     * @return void
     */
    public function test_status_actions(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $card = $generator->create_card([
            'courseid' => $course->id, 'source' => deck::SOURCE_STUDENT, 'status' => deck::STATUS_PENDING,
        ]);
        $moderation = new moderation((int)$course->id, 2);

        $sink = $this->redirectEvents();
        $this->assertSame('done_approve', $moderation->apply(moderation::ACTION_APPROVE, (int)$card->id));
        $this->assertSame(deck::STATUS_ACTIVE, $DB->get_field('block_spacedeck_cards', 'status', ['id' => $card->id]));
        $moderation->apply(moderation::ACTION_HIDE, (int)$card->id);
        $this->assertSame(deck::STATUS_HIDDEN, $DB->get_field('block_spacedeck_cards', 'status', ['id' => $card->id]));
        $moderation->apply(moderation::ACTION_SHOW, (int)$card->id);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(3, $events);
        $this->assertInstanceOf(card_updated::class, $events[0]);
        $this->assertSame(['approved', 'hidden', 'shown'], array_map(fn($event) => $event->other['action'], $events));

        // A card that a teacher has hidden is not approved by a page that still shows it as waiting.
        $moderation->apply(moderation::ACTION_HIDE, (int)$card->id);
        $this->expectException(moodle_exception::class);
        $moderation->apply(moderation::ACTION_APPROVE, (int)$card->id);
    }

    /**
     * Personal quiz cards and cards of other courses cannot be moderated.
     *
     * @return void
     */
    public function test_personal_and_foreign_cards_refused(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $personal = $generator->create_card([
            'courseid' => $course->id, 'source' => deck::SOURCE_QUIZ, 'ownerid' => $user->id,
        ]);
        $foreign = $generator->create_card(['courseid' => $other->id]);
        $moderation = new moderation((int)$course->id, 2);

        foreach ([$personal, $foreign] as $card) {
            try {
                $moderation->apply(moderation::ACTION_HIDE, (int)$card->id);
                $this->fail('A card outside the shared deck was changed.');
            } catch (moodle_exception $e) {
                $this->assertSame('error_cardnotfound', $e->errorcode);
            }
        }
    }

    /**
     * Closing reports and deleting a card.
     *
     * @return void
     */
    public function test_resolve_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $card = $generator->create_card(['courseid' => $course->id]);
        $generator->create_state((int)$card->id, (int)$user->id, time());
        foreach ([0, 1] as $resolved) {
            $DB->insert_record('block_spacedeck_flags', (object)[
                'cardid' => $card->id, 'userid' => $user->id, 'reason' => 'wrong', 'details' => '',
                'resolved' => $resolved, 'timecreated' => 100, 'timemodified' => 100,
            ]);
        }
        $moderation = new moderation((int)$course->id, 2);
        $this->assertSame(1, $moderation->count_open_flags());
        $this->assertCount(1, $moderation->open_flags());
        [$cards, $total] = $moderation->list_cards('all', 0, 10);
        $this->assertSame(1, $total);
        $this->assertEquals(1, $cards[0]->openflags);

        $moderation->apply(moderation::ACTION_RESOLVE, (int)$card->id);
        $this->assertSame(0, $moderation->count_open_flags());
        $this->assertSame(1, $DB->count_records('block_spacedeck_flags', ['timemodified' => 100]));

        $sink = $this->redirectEvents();
        $moderation->apply(moderation::ACTION_DELETE, (int)$card->id);
        $events = $sink->get_events();
        $sink->close();
        $this->assertInstanceOf(card_deleted::class, $events[0]);
        $this->assertFalse($DB->record_exists('block_spacedeck_cards', ['id' => $card->id]));
        $this->assertFalse($DB->record_exists('block_spacedeck_state', ['cardid' => $card->id]));
        $this->assertFalse($DB->record_exists('block_spacedeck_flags', ['cardid' => $card->id]));
        $this->assertSame(['all' => 0, 'active' => 0, 'pending' => 0, 'hidden' => 0], $moderation->count_by_status());
    }

    /**
     * A second click, or a second teacher, finds the work done and gets no error and no second entry in the log.
     *
     * @return void
     */
    public function test_done_already(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $card = $generator->create_card([
            'courseid' => $course->id, 'source' => deck::SOURCE_STUDENT, 'status' => deck::STATUS_PENDING,
        ]);
        $first = new moderation((int)$course->id, 2);
        $second = new moderation((int)$course->id, 3);
        $sink = $this->redirectEvents();
        foreach (['approve', 'hide', 'show', 'delete'] as $action) {
            $this->assertSame('done_' . $action, $first->apply($action, (int)$card->id));
            $this->assertSame('done_' . $action, $second->apply($action, (int)$card->id));
        }
        $this->assertCount(4, $sink->get_events());

        // A card of another course is still there, so its deletion is refused.
        $foreign = $generator->create_card(['courseid' => $this->getDataGenerator()->create_course()->id]);
        $this->expectException(moodle_exception::class);
        $first->apply('delete', (int)$foreign->id);
    }
}
