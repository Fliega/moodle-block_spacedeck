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

namespace block_spacedeck\backup;

use backup;
use backup_controller;
use block_spacedeck\local\card_files;
use block_spacedeck\local\deck;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_spacedeck_block_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_spacedeck_block_structure_step::class)]
/**
 * Tests for backing up and restoring a course deck.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_spacedeck_block_structure_step
 * @covers     \restore_spacedeck_block_structure_step
 */
final class restore_test extends \advanced_testcase {
    /**
     * Back up a course and restore it into a new course.
     *
     * @param \stdClass $course Course to copy.
     * @param bool $users Whether to include user data.
     * @param string[] $changes Replacements in the file of the deck, keyed by pattern.
     * @return int New course id.
     */
    private function backup_and_restore(\stdClass $course, bool $users, array $changes = []): int {
        global $CFG, $USER;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $folder = 'spacedeck-' . ($users ? 'users' : 'nousers');
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $folder);
        $bc->destroy();
        foreach (glob("$CFG->tempdir/backup/$folder/course/blocks/spacedeck_*/spacedeck.xml") as $path) {
            $changed = preg_replace(array_keys($changes), array_values($changes), file_get_contents($path), -1, $count);
            $this->assertGreaterThanOrEqual(count($changes), $count);
            file_put_contents($path, $changed);
        }

        $newcourseid = restore_dbops::create_new_course(
            $course->fullname,
            $course->shortname . '-' . $folder,
            $course->category
        );
        $rc = new restore_controller(
            $folder,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($users);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int)$newcourseid;
    }

    /**
     * Build a course deck with every kind of card and learner data.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} Course, learner and the teacher card.
     */
    private function build_course(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        /** @var \block_spacedeck_generator $deckgen */
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course(['numsections' => 2]);
        $learner = $generator->create_and_enrol($course, 'student');
        $classmate = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, [
            'deckmode' => deck::MODE_COLLABORATIVE,
            'examdate' => $course->startdate + 30 * DAYSECS,
        ]);
        $section = $DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 1]);

        $curated = $deckgen->create_card(['courseid' => $course->id, 'sectionid' => $section,
            'fronthtml' => 'Teacher <img src="@@PLUGINFILE@@/cell.png" alt="">']);
        card_files::add(
            \context_course::instance((int)$course->id),
            (int)$curated->id,
            card_files::AREA_FRONT,
            ['/cell.png' => 'picture']
        );
        $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_QUIZ, 'ownerid' => $learner->id,
            'creatorid' => 0]);
        $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_STUDENT, 'creatorid' => $learner->id]);
        $suggestion = $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_STUDENT,
            'status' => deck::STATUS_PENDING, 'creatorid' => $learner->id, 'votes' => 1]);

        $deckgen->create_state($curated->id, (int)$learner->id, time() + DAYSECS);
        $DB->insert_record('block_spacedeck_logs', (object)['userid' => $learner->id, 'cardid' => $curated->id,
            'courseid' => $course->id, 'rating' => 3, 'state' => 'new', 'timecreated' => time()]);
        $DB->insert_record('block_spacedeck_votes', (object)['userid' => $classmate->id, 'cardid' => $suggestion->id,
            'timecreated' => time()]);
        $DB->insert_record('block_spacedeck_flags', (object)['userid' => $classmate->id, 'cardid' => $curated->id,
            'reason' => 'unclear', 'details' => '', 'resolved' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        return [$course, $learner, $curated];
    }

    /**
     * With user data every card and all learner data come across, mapped to the new course.
     *
     * @return void
     */
    public function test_restore_with_users(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learner] = $this->build_course();

        $newcourseid = $this->backup_and_restore($course, true);

        $cards = $DB->get_records('block_spacedeck_cards', ['courseid' => $newcourseid], 'id');
        $this->assertCount(4, $cards);
        $teacher = $DB->get_record('block_spacedeck_cards', ['courseid' => $newcourseid, 'source' => deck::SOURCE_CURATED]);
        $newsection = $DB->get_field('course_sections', 'id', ['course' => $newcourseid, 'section' => 1]);
        $this->assertEquals($newsection, $teacher->sectionid);
        $this->assertTrue($DB->record_exists('block_spacedeck_state', ['cardid' => $teacher->id, 'userid' => $learner->id]));
        $this->assertSame(1, $DB->count_records('block_spacedeck_logs', ['courseid' => $newcourseid]));
        $this->assertTrue($DB->record_exists('block_spacedeck_flags', ['cardid' => $teacher->id]));
        $pending = $DB->get_record('block_spacedeck_cards', ['courseid' => $newcourseid, 'status' => deck::STATUS_PENDING]);
        $this->assertEquals(1, $pending->votes);
        $this->assertEquals($learner->id, $pending->creatorid);

        $config = deck::course_config($newcourseid);
        $this->assertSame(deck::MODE_COLLABORATIVE, $config->deckmode);
        $this->assertGreaterThan(0, $config->examdate);
    }

    /**
     * Without user data only the shared deck comes across.
     *
     * @return void
     */
    public function test_restore_without_users(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->build_course();

        $newcourseid = $this->backup_and_restore($course, false);

        $cards = $DB->get_records('block_spacedeck_cards', ['courseid' => $newcourseid]);
        $this->assertCount(2, $cards);
        $teacher = $DB->get_record('block_spacedeck_cards', ['courseid' => $newcourseid, 'source' => deck::SOURCE_CURATED]);
        $file = get_file_storage()->get_file(
            \context_course::instance($newcourseid)->id,
            'block_spacedeck',
            card_files::AREA_FRONT,
            $teacher->id,
            '/',
            'cell.png'
        );
        $this->assertNotFalse($file);
        $this->assertSame('picture', $file->get_content());
        foreach ($cards as $card) {
            $this->assertSame(deck::STATUS_ACTIVE, $card->status);
            $this->assertNull($card->ownerid);
            $this->assertEquals(0, $card->votes);
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($cards));
        $this->assertSame(0, $DB->count_records_select('block_spacedeck_state', "cardid $insql", $params));
        $this->assertSame(0, $DB->count_records_select('block_spacedeck_flags', "cardid $insql", $params));
    }

    /**
     * A backup file that was changed by hand brings in no impossible values and no quiz card for everybody.
     *
     * @return void
     */
    public function test_restore_of_impossible_values(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->build_course();
        $newcourseid = $this->backup_and_restore($course, true, [
            '~<ownerid>\d+</ownerid>~' => '<ownerid>$@NULL@$</ownerid>',
            '~<status>pending</status>~' => '<status>published</status>',
            '~<fronthtmlformat>1</fronthtmlformat>~' => '<fronthtmlformat>77</fronthtmlformat>',
            '~<difficulty>[^<]+</difficulty>~' => '<difficulty>-4</difficulty>',
            '~<stability>[^<]+</stability>~' => '<stability>99999999999999</stability>',
            '~<rating>3</rating>~' => '<rating>9</rating>',
            '~<reason>unclear</reason>~' => '<reason>nonsense</reason>',
        ]);

        $cards = $DB->get_records('block_spacedeck_cards', ['courseid' => $newcourseid]);
        $this->assertCount(3, $cards);
        $this->assertNotContains(deck::SOURCE_QUIZ, array_column($cards, 'source'));
        $this->assertEqualsCanonicalizing(['active', 'active', 'hidden'], array_column($cards, 'status'));
        $this->assertEquals([FORMAT_HTML], array_values(array_unique(array_column($cards, 'fronthtmlformat'))));
        [$insql, $params] = $DB->get_in_or_equal(array_keys($cards));
        $state = $DB->get_record_select('block_spacedeck_state', "cardid $insql", $params, '*', MUST_EXIST);
        $this->assertEquals([1, 36500], [(float)$state->difficulty, (float)$state->stability]);
        $this->assertSame(0, $DB->count_records('block_spacedeck_logs', ['courseid' => $newcourseid]));
        $this->assertSame('other', $DB->get_field_select('block_spacedeck_flags', 'reason', "cardid $insql", $params));
    }
}
