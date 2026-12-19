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

/**
 * Tests for deck settings, pauses and data removal.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\local\deck
 */
#[\PHPUnit\Framework\Attributes\CoversClass(deck::class)]
final class deck_test extends \advanced_testcase {
    /**
     * Insert a card with a studied state.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @param int $lastreview Last review time.
     * @param int $nextdue Next review time.
     * @param array $card Card fields to override.
     * @return int Card id.
     */
    private function studied_card(int $courseid, int $userid, int $lastreview, int $nextdue, array $card = []): int {
        global $DB;
        $cardid = (int)$DB->insert_record('block_spacedeck_cards', (object)($card + [
            'courseid' => $courseid,
            'source' => deck::SOURCE_CURATED,
            'creatorid' => 2,
            'fronthtml' => 'Front',
            'backhtml' => 'Back',
            'status' => deck::STATUS_ACTIVE,
            'timecreated' => $lastreview,
            'timemodified' => $lastreview,
        ]));
        $DB->insert_record('block_spacedeck_state', (object)[
            'userid' => $userid,
            'cardid' => $cardid,
            'difficulty' => 5,
            'stability' => 4,
            'retrievability' => 0.9,
            'reps' => 2,
            'lapses' => 0,
            'state' => 'review',
            'lastreview' => $lastreview,
            'nextdue' => $nextdue,
            'timecreated' => $lastreview,
            'timemodified' => $lastreview,
        ]);
        return $cardid;
    }

    /**
     * Turning the pause off moves studied cards by the length of the pause, once.
     *
     * @return void
     */
    public function test_settle_pauses_after_switch(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cardid = $this->studied_card((int)$course->id, 5, 1000, 5000);

        $previous = deck::resolve_config(null);
        $paused = deck::resolve_config((object)['freezenow' => 1]);
        $this->assertTrue(deck::settle_pauses((int)$course->id, $previous, $paused, 2000));
        $this->assertSame(2000, $paused->freezenowsince);

        $resumed = deck::resolve_config(null);
        $this->assertTrue(deck::settle_pauses((int)$course->id, $paused, $resumed, 2600));
        $this->assertSame(2600, $resumed->pauseshiftedto);
        $state = $DB->get_record('block_spacedeck_state', ['cardid' => $cardid]);
        $this->assertEquals(1600, $state->lastreview);
        $this->assertEquals(5600, $state->nextdue);

        // Saving again changes nothing.
        $again = deck::resolve_config((object)['pauseshiftedto' => 2600]);
        $this->assertFalse(deck::settle_pauses((int)$course->id, $resumed, $again, 3000));
        $this->assertEquals(5600, $DB->get_field('block_spacedeck_state', 'nextdue', ['cardid' => $cardid]));
    }

    /**
     * An ended pause window is applied once; cards studied after it are left alone.
     *
     * @return void
     */
    public function test_settle_pause_window(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $before = $this->studied_card((int)$course->id, 5, 1000, 3000);
        $after = $this->studied_card((int)$course->id, 6, 4500, 9000);

        $config = deck::resolve_config((object)['freezestart' => 2000, 'freezeend' => 4000]);
        $this->assertTrue(deck::settle_pauses((int)$course->id, $config, $config, 5000));
        $this->assertSame(4000, $config->pauseshiftedto);
        $this->assertEquals(5000, $DB->get_field('block_spacedeck_state', 'nextdue', ['cardid' => $before]));
        $this->assertEquals(9000, $DB->get_field('block_spacedeck_state', 'nextdue', ['cardid' => $after]));

        $this->assertFalse(deck::settle_pauses((int)$course->id, $config, $config, 6000));
        $this->assertEquals(5000, $DB->get_field('block_spacedeck_state', 'nextdue', ['cardid' => $before]));
    }

    /**
     * Deleting a user removes their progress and personal cards but keeps the cards they wrote as a teacher.
     *
     * @return void
     */
    public function test_delete_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $teachercard = $this->studied_card((int)$course->id, 9, 1000, 2000, ['creatorid' => $user->id]);
        $personal = $this->studied_card((int)$course->id, (int)$user->id, 1000, 2000, [
            'source' => deck::SOURCE_QUIZ,
            'ownerid' => $user->id,
            'creatorid' => 0,
        ]);

        delete_user($user);

        $this->assertFalse($DB->record_exists('block_spacedeck_cards', ['id' => $personal]));
        $this->assertFalse($DB->record_exists('block_spacedeck_state', ['userid' => $user->id]));
        $this->assertEquals(0, $DB->get_field('block_spacedeck_cards', 'creatorid', ['id' => $teachercard]));
        $this->assertTrue($DB->record_exists('block_spacedeck_state', ['cardid' => $teachercard, 'userid' => 9]));
    }

    /**
     * Deleting a course removes its deck.
     *
     * @return void
     */
    public function test_course_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->studied_card((int)$course->id, 5, 1000, 2000);
        delete_course($course, false);
        $this->assertSame(0, $DB->count_records('block_spacedeck_cards', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('block_spacedeck_state'));
    }

    /**
     * The course settings cache knows when a block is added.
     *
     * @return void
     */
    public function test_course_config(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertNull(deck::course_config((int)$course->id));

        $block = $this->getDataGenerator()->create_block('spacedeck', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'configdata' => base64_encode(serialize((object)['deckmode' => deck::MODE_CURATED])),
        ]);
        deck::purge_course_config((int)$course->id);
        $config = deck::course_config((int)$course->id);
        $this->assertSame(deck::MODE_CURATED, $config->deckmode);
        $this->assertSame((int)$block->id, $config->blockinstanceid);
    }
}
