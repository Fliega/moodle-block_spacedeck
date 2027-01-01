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

use block_spacedeck\local\deck;
use block_spacedeck\local\queue;
use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(get_queue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(queue::class)]
/**
 * Tests for the study queue web service.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\external\get_queue
 * @covers     \block_spacedeck\local\queue
 */
final class get_queue_test extends \advanced_testcase {
    /**
     * Call the service as the current user and clean the result like the web service layer does.
     *
     * @param int $courseid Course, or 0.
     * @param int $sectionid Section filter.
     * @param int $limit Most cards.
     * @param string $tag Tag filter.
     * @return array
     */
    private function call(int $courseid, int $sectionid = 0, int $limit = 20, string $tag = ''): array {
        $result = get_queue::execute($courseid, $sectionid, $limit, $tag);
        return external_api::clean_returnvalue(get_queue::execute_returns(), $result);
    }

    /**
     * Names and tags with signs do not end the session, also on sites that keep tags in names.
     *
     * @return void
     */
    public function test_names_with_signs(): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        $generator = $this->getDataGenerator();
        /** @var \block_spacedeck_generator $deckgen */
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course(['fullname' => 'A & B: p<0.05 <b>now</b>']);
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID]);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => ',n<30 & p<0.05,']);
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $card = $this->call((int)$course->id)['cards'][0];
        $this->assertSame('A & B: p<0.05 now', $card['coursename']);
        $this->assertSame(['n<30 & p<0.05'], $card['tags']);
    }

    /**
     * Due cards come first, oldest due first, then new cards up to the daily limit; cards outside the deck mode,
     * hidden cards and other learners' personal cards are left out.
     *
     * @return void
     */
    public function test_course_queue(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        /** @var \block_spacedeck_generator $deckgen */
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID, 'newperday' => 2]);
        $now = time();

        $lateduecard = $deckgen->create_card(['courseid' => $course->id, 'fronthtml' => 'Due later']);
        $deckgen->create_state($lateduecard->id, (int)$learner->id, $now - HOURSECS);
        $earlyduecard = $deckgen->create_card(['courseid' => $course->id, 'fronthtml' => 'Due first']);
        $deckgen->create_state($earlyduecard->id, (int)$learner->id, $now - DAYSECS);
        $notdue = $deckgen->create_card(['courseid' => $course->id]);
        $deckgen->create_state($notdue->id, (int)$learner->id, $now + DAYSECS);

        $mine = $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_QUIZ, 'ownerid' => $learner->id,
            'creatorid' => 0, 'timecreated' => $now - 30]);
        $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_QUIZ, 'ownerid' => $other->id,
            'creatorid' => 0]);
        $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_STUDENT]);
        $deckgen->create_card(['courseid' => $course->id, 'status' => deck::STATUS_HIDDEN]);
        $newcurated = $deckgen->create_card(['courseid' => $course->id, 'timecreated' => $now - 20]);
        $deckgen->create_card(['courseid' => $course->id, 'timecreated' => $now - 10]);

        $this->setUser($learner);
        $result = $this->call((int)$course->id);

        $this->assertFalse($result['frozen']);
        $this->assertSame(2, $result['duecount']);
        $this->assertSame(2, $result['newcount']);
        $ids = array_column($result['cards'], 'id');
        $this->assertSame([$earlyduecard->id, $lateduecard->id, $mine->id, $newcurated->id], $ids);
        $this->assertFalse($result['cards'][0]['isnew']);
        $this->assertTrue($result['cards'][2]['isnew']);
        $this->assertCount(4, $result['cards'][0]['intervals']);
        $this->assertSame('Due first', $result['cards'][0]['fronthtml']);

        // Limit keeps the counts but returns fewer cards.
        $limited = $this->call((int)$course->id, 0, 1);
        $this->assertSame([$earlyduecard->id], array_column($limited['cards'], 'id'));
        $this->assertSame(2, $limited['duecount']);
    }

    /**
     * The tag filter keeps due and new cards with the tag, ignoring case and never matching part of a tag; it combines
     * with the section filter. The deck offers the tags of the cards the learner can study.
     *
     * @return void
     */
    public function test_tag_filter(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        /** @var \block_spacedeck_generator $deckgen */
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course(['numsections' => 2]);
        $learner = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID]);
        $section1 = (int)$DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 1]);
        $now = time();

        $due = $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Cells,Biology', 'sectionid' => $section1]);
        $deckgen->create_state($due->id, (int)$learner->id, $now - HOURSECS);
        $new = $deckgen->create_card(['courseid' => $course->id, 'tags' => 'cells']);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Cellsalts']);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Genetics']);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Hidden', 'status' => deck::STATUS_HIDDEN]);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Theirs', 'source' => deck::SOURCE_QUIZ,
            'ownerid' => $other->id, 'creatorid' => 0]);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Mine', 'source' => deck::SOURCE_QUIZ,
            'ownerid' => $learner->id, 'creatorid' => 0]);

        $this->setUser($learner);
        $result = $this->call((int)$course->id, 0, 20, 'CELLS');
        $this->assertSame([$due->id, $new->id], array_column($result['cards'], 'id'));
        $this->assertSame(1, $result['duecount']);
        $this->assertSame(1, $result['newcount']);

        $this->assertSame([$due->id], array_column($this->call((int)$course->id, $section1, 20, 'cells')['cards'], 'id'));
        $this->assertSame([], $this->call((int)$course->id, 0, 20, 'cell')['cards']);

        $config = deck::course_config((int)$course->id);
        $this->assertSame(
            ['Biology', 'Cells', 'Cellsalts', 'Genetics', 'Mine'],
            deck::study_tags((int)$learner->id, (int)$course->id, $config)
        );
    }

    /**
     * Cards met for the first time today count against the daily limit of new cards.
     *
     * @return void
     */
    public function test_new_cards_limit_counts_today(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        /** @var \block_spacedeck_generator $deckgen */
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_CURATED, 'newperday' => 1]);
        $met = $deckgen->create_card(['courseid' => $course->id]);
        $deckgen->create_card(['courseid' => $course->id]);
        $DB->insert_record('block_spacedeck_logs', (object)[
            'userid' => $learner->id, 'cardid' => $met->id, 'courseid' => $course->id, 'rating' => 3, 'state' => 'new',
            'timecreated' => time(),
        ]);
        $deckgen->create_state($met->id, (int)$learner->id, time() + DAYSECS);

        $this->setUser($learner);
        $result = $this->call((int)$course->id);
        $this->assertSame(0, $result['newcount']);
        $this->assertSame([], $result['cards']);
    }

    /**
     * A paused deck returns no cards.
     *
     * @return void
     */
    public function test_frozen_deck(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['freezenow' => 1]);
        $deckgen->create_card(['courseid' => $course->id]);

        $this->setUser($learner);
        $result = $this->call((int)$course->id);
        $this->assertTrue($result['frozen']);
        $this->assertSame([], $result['cards']);
    }

    /**
     * The Dashboard queue gathers due cards from every course with a deck, skipping paused decks.
     *
     * @return void
     */
    public function test_dashboard_queue(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $learner = $generator->create_user();
        $now = time();
        $expected = [];
        foreach ([0, 1, 2] as $index) {
            $course = $generator->create_course();
            $generator->enrol_user($learner->id, $course->id, 'student');
            $deckgen->create_course_deck((int)$course->id, ['newperday' => 0, 'freezenow' => $index === 2 ? 1 : 0]);
            $card = $deckgen->create_card(['courseid' => $course->id]);
            $deckgen->create_state($card->id, (int)$learner->id, $now - ($index + 1) * HOURSECS);
            if ($index !== 2) {
                $expected[] = $card->id;
            }
        }

        $this->setUser($learner);
        $result = $this->call(0);
        $this->assertSame(2, $result['duecount']);
        $this->assertSame(array_reverse($expected), array_column($result['cards'], 'id'));
        $this->assertNotEmpty($result['cards'][0]['coursename']);
    }

    /**
     * Course name and tags are plain text, the player does not decode them.
     *
     * @return void
     */
    public function test_names_are_plain_text(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Speed & style']);
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $deckgen->create_course_deck((int)$course->id);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'R & D']);

        $this->setUser($learner);
        $card = $this->call((int)$course->id)['cards'][0];
        $this->assertSame('Speed & style', $card['coursename']);
        $this->assertSame(['R & D'], $card['tags']);
    }

    /**
     * Users without the study capability, and courses without a deck, are refused.
     *
     * @return void
     */
    public function test_access(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $this->setUser($learner);
        try {
            $this->call((int)$course->id);
            $this->fail('A course without a deck must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_nodeck', $e->errorcode);
        }

        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);
        $outsider = $generator->create_user();
        $this->setUser($outsider);
        $this->expectException(\require_login_exception::class);
        $this->call((int)$course->id);
    }

    /**
     * With the usual setting of Moodle a tag such as "p<0.05" stays whole, can be chosen and finds its cards.
     *
     * @return void
     */
    public function test_tag_with_sign(): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID]);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Tests,p<0.05']);
        $deckgen->create_card(['courseid' => $course->id, 'tags' => 'Tests']);
        $learner = $generator->create_and_enrol($course, 'student');
        $this->setUser($learner);
        $config = deck::course_config((int)$course->id);
        $widget = new \block_spacedeck\output\block_widget((int)$course->id, (int)$learner->id, $config, time());
        $tags = $widget->export_for_template($PAGE->get_renderer('core'))['focus']['tags'];
        $this->assertSame(['p<0.05', 'Tests'], array_column($tags, 'name'));
        $cards = $this->call((int)$course->id, 0, 20, $tags[0]['value'])['cards'];
        $this->assertSame([['Tests', 'p<0.05']], array_column($cards, 'tags'));
    }
}
