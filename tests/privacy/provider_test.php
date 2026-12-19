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

namespace block_spacedeck\privacy;

use context_course;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var stdClass Course with the deck. */
    private stdClass $course;

    /** @var stdClass Second course, used to check data stays apart. */
    private stdClass $othercourse;

    /** @var stdClass Teacher who wrote the curated card. */
    private stdClass $teacher;

    /** @var stdClass Learner with data in both courses. */
    private stdClass $learner;

    /** @var stdClass Learner with data in the first course only. */
    private stdClass $peer;

    /** @var stdClass Curated card written by the teacher. */
    private stdClass $curated;

    /** @var stdClass Card suggested by the learner. */
    private stdClass $suggested;

    /** @var stdClass Personal quiz card of the learner. */
    private stdClass $quizcard;

    /**
     * Two courses, a teacher, two learners and one row in every table.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');

        $this->course = $generator->create_course();
        $this->othercourse = $generator->create_course();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->learner = $generator->create_and_enrol($this->course, 'student');
        $this->peer = $generator->create_and_enrol($this->course, 'student');
        $generator->enrol_user($this->learner->id, $this->othercourse->id, 'student');
        $deckgen->create_course_deck((int)$this->course->id, ['deckmode' => 'collaborative']);
        $deckgen->create_course_deck((int)$this->othercourse->id);

        $courseid = (int)$this->course->id;
        $this->curated = $deckgen->create_card([
            'courseid' => $courseid,
            'creatorid' => $this->teacher->id,
            'fronthtml' => 'Capital of France?',
            'backhtml' => 'Paris',
        ]);
        $this->suggested = $deckgen->create_card([
            'courseid' => $courseid,
            'source' => 'student',
            'creatorid' => $this->learner->id,
            'fronthtml' => 'Learner suggestion',
            'status' => 'pending',
            'votes' => 1,
        ]);
        $this->quizcard = $deckgen->create_card([
            'courseid' => $courseid,
            'source' => 'quiz_auto',
            'creatorid' => 0,
            'ownerid' => $this->learner->id,
            'fronthtml' => 'Missed quiz question',
        ]);

        $now = time();
        foreach ([$this->curated, $this->quizcard] as $card) {
            $deckgen->create_state((int)$card->id, (int)$this->learner->id, $now + DAYSECS);
            $this->add_log((int)$card->id, (int)$this->learner->id, $courseid, $now);
        }
        $deckgen->create_state((int)$this->curated->id, (int)$this->peer->id, $now + DAYSECS);
        $this->add_log((int)$this->curated->id, (int)$this->peer->id, $courseid, $now);
        $this->add_vote((int)$this->suggested->id, (int)$this->peer->id);
        $this->add_flag((int)$this->curated->id, (int)$this->learner->id);

        $othercard = $deckgen->create_card(['courseid' => $this->othercourse->id, 'creatorid' => $this->teacher->id]);
        $deckgen->create_state((int)$othercard->id, (int)$this->learner->id, $now + DAYSECS);
        $this->add_log((int)$othercard->id, (int)$this->learner->id, (int)$this->othercourse->id, $now);
    }

    /**
     * Every table is described, and card files are linked to the file subsystem.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('block_spacedeck'))->get_collection();
        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing([
            'block_spacedeck_cards',
            'block_spacedeck_state',
            'block_spacedeck_logs',
            'block_spacedeck_votes',
            'block_spacedeck_flags',
            'core_files',
        ], $names);
    }

    /**
     * Course contexts are found for learners, teachers and voters.
     *
     * @return void
     */
    public function test_get_contexts_for_userid(): void {
        $ctx = context_course::instance($this->course->id)->id;
        $otherctx = context_course::instance($this->othercourse->id)->id;

        $this->assertEqualsCanonicalizing(
            [$ctx, $otherctx],
            provider::get_contexts_for_userid((int)$this->learner->id)->get_contextids()
        );
        $this->assertEqualsCanonicalizing(
            [$ctx, $otherctx],
            provider::get_contexts_for_userid((int)$this->teacher->id)->get_contextids()
        );
        $this->assertEquals([$ctx], array_values(provider::get_contexts_for_userid((int)$this->peer->id)->get_contextids()));

        $stranger = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid((int)$stranger->id)->get_contextids());
    }

    /**
     * Users with data in a course context are listed.
     *
     * @return void
     */
    public function test_get_users_in_context(): void {
        $context = context_course::instance($this->course->id);
        $userlist = new userlist($context, 'block_spacedeck');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [$this->teacher->id, $this->learner->id, $this->peer->id],
            $userlist->get_userids()
        );

        $userlist = new userlist(\context_system::instance(), 'block_spacedeck');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }

    /**
     * The export holds the learner's cards, memory, reviews and reports, and nothing of other learners.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $context = context_course::instance($this->course->id);
        $this->export_context_data_for_user((int)$this->learner->id, $context, 'block_spacedeck');

        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data([get_string('pluginname', 'block_spacedeck')]);

        $fronts = array_column($data->cards, 'front');
        $this->assertEqualsCanonicalizing(['Learner suggestion', 'Missed quiz question'], $fronts);
        $this->assertCount(2, $data->memory);
        $this->assertCount(2, $data->reviews);
        $this->assertCount(1, $data->flags);
        $this->assertSame('Capital of France?', $data->flags[0]['card']);
        $this->assertFalse(property_exists($data, 'votes'));

        $peerctx = context_course::instance($this->course->id);
        writer::reset();
        $this->export_context_data_for_user((int)$this->peer->id, $peerctx, 'block_spacedeck');
        $peerdata = writer::with_context($peerctx)->get_data([get_string('pluginname', 'block_spacedeck')]);
        $this->assertCount(1, $peerdata->votes);
        $this->assertFalse(property_exists($peerdata, 'cards'));
    }

    /**
     * Clearing a course removes learner data and personal cards but keeps teacher cards without an author.
     *
     * @return void
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context(context_course::instance($this->course->id));

        $courseid = (int)$this->course->id;
        $cards = $DB->get_records('block_spacedeck_cards', ['courseid' => $courseid]);
        $this->assertSame([(int)$this->curated->id], array_map('intval', array_keys($cards)));
        $this->assertSame(0, (int)$cards[$this->curated->id]->creatorid);
        $this->assertSame(0, $DB->count_records('block_spacedeck_logs', ['courseid' => $courseid]));
        $this->assertSame(0, $DB->count_records('block_spacedeck_state', ['cardid' => $this->curated->id]));
        $this->assertSame(0, $DB->count_records('block_spacedeck_flags'));
        $this->assertSame(0, $DB->count_records('block_spacedeck_votes'));

        // The other course is untouched.
        $this->assertSame(1, $DB->count_records('block_spacedeck_logs', ['courseid' => $this->othercourse->id]));
        $this->assertSame(1, $DB->count_records('block_spacedeck_state', ['userid' => $this->learner->id]));
    }

    /**
     * Deleting one user in one course leaves their other course and other learners alone.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $context = context_course::instance($this->course->id);
        provider::delete_data_for_user(new approved_contextlist($this->learner, 'block_spacedeck', [$context->id]));

        $this->assertFalse($DB->record_exists('block_spacedeck_cards', ['id' => $this->quizcard->id]));
        $this->assertFalse($DB->record_exists('block_spacedeck_cards', ['id' => $this->suggested->id]));
        $this->assertFalse($DB->record_exists('block_spacedeck_votes', ['cardid' => $this->suggested->id]));
        $this->assertTrue($DB->record_exists('block_spacedeck_cards', ['id' => $this->curated->id]));
        $this->assertSame(0, $DB->count_records('block_spacedeck_flags'));
        $this->assertSame(0, $DB->count_records('block_spacedeck_logs', [
            'userid' => $this->learner->id,
            'courseid' => $this->course->id,
        ]));
        $this->assertSame(1, $DB->count_records('block_spacedeck_logs', [
            'userid' => $this->learner->id,
            'courseid' => $this->othercourse->id,
        ]));
        $this->assertSame(1, $DB->count_records('block_spacedeck_state', ['userid' => $this->learner->id]));
        $this->assertSame(1, $DB->count_records('block_spacedeck_state', ['userid' => $this->peer->id]));
    }

    /**
     * Deleting a list of users: the teacher's card stays without an author, a vote recount follows.
     *
     * @return void
     */
    public function test_delete_data_for_users(): void {
        global $DB;
        $context = context_course::instance($this->course->id);
        provider::delete_data_for_users(new approved_userlist($context, 'block_spacedeck', [
            (int)$this->teacher->id,
            (int)$this->peer->id,
        ]));

        $this->assertSame(0, (int)$DB->get_field('block_spacedeck_cards', 'creatorid', ['id' => $this->curated->id]));
        $this->assertSame(0, (int)$DB->get_field('block_spacedeck_cards', 'votes', ['id' => $this->suggested->id]));
        $this->assertSame(0, $DB->count_records('block_spacedeck_state', ['userid' => $this->peer->id]));
        $this->assertSame(0, $DB->count_records('block_spacedeck_logs', ['userid' => $this->peer->id]));
        $this->assertSame(3, $DB->count_records('block_spacedeck_state', ['userid' => $this->learner->id]));
        $this->assertSame(1, $DB->count_records('block_spacedeck_flags', ['userid' => $this->learner->id]));
    }

    /**
     * Store one rating in the review log.
     *
     * @param int $cardid Card.
     * @param int $userid Learner.
     * @param int $courseid Course.
     * @param int $time When.
     * @return void
     */
    private function add_log(int $cardid, int $userid, int $courseid, int $time): void {
        global $DB;
        $DB->insert_record('block_spacedeck_logs', (object)[
            'userid' => $userid,
            'cardid' => $cardid,
            'courseid' => $courseid,
            'rating' => 3,
            'state' => 'review',
            'elapseddays' => 1,
            'scheduleddays' => 3,
            'responsetimems' => 2400,
            'timecreated' => $time,
        ]);
    }

    /**
     * Store one upvote.
     *
     * @param int $cardid Card.
     * @param int $userid Learner.
     * @return void
     */
    private function add_vote(int $cardid, int $userid): void {
        global $DB;
        $DB->insert_record('block_spacedeck_votes', (object)['cardid' => $cardid, 'userid' => $userid, 'timecreated' => time()]);
    }

    /**
     * Store one open report.
     *
     * @param int $cardid Card.
     * @param int $userid Learner.
     * @return void
     */
    private function add_flag(int $cardid, int $userid): void {
        global $DB;
        $now = time();
        $DB->insert_record('block_spacedeck_flags', (object)[
            'cardid' => $cardid,
            'userid' => $userid,
            'reason' => 'unclear',
            'details' => 'Which France?',
            'resolved' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }
}
