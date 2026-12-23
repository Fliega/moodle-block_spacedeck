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

use context_course;

#[\PHPUnit\Framework\Attributes\CoversClass(card_files::class)]
/**
 * Tests for the files of shared cards.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\local\card_files
 * @covers     ::block_spacedeck_can_see_card_files
 */
final class card_files_test extends \advanced_testcase {
    /**
     * Number of files of a card.
     *
     * @param context_course $context Course context.
     * @param int $cardid Card.
     * @return int
     */
    private function count_files(context_course $context, int $cardid): int {
        $fs = get_file_storage();
        $count = 0;
        foreach (card_files::AREAS as $area) {
            $count += count($fs->get_area_files($context->id, 'block_spacedeck', $area, $cardid, 'id', false));
        }
        return $count;
    }

    /**
     * Files are stored once per path, links are rewritten, and deleting a card deletes its files only.
     *
     * @return void
     */
    public function test_add_rewrite_delete(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $deckgen = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $deckgen->create_course_deck((int)$course->id);
        $context = context_course::instance((int)$course->id);
        $card = $deckgen->create_card(['courseid' => $course->id]);
        $other = $deckgen->create_card(['courseid' => $course->id]);

        card_files::add($context, (int)$card->id, card_files::AREA_FRONT, ['/a.png' => 'A', '/sub/b.png' => 'B']);
        card_files::add($context, (int)$card->id, card_files::AREA_FRONT, ['/a.png' => 'changed']);
        card_files::add($context, (int)$card->id, card_files::AREA_BACK, ['/c.png' => 'C']);
        card_files::add($context, (int)$other->id, card_files::AREA_BACK, ['/d.png' => 'D']);
        $this->assertSame(3, $this->count_files($context, (int)$card->id));
        $file = get_file_storage()->get_file($context->id, 'block_spacedeck', card_files::AREA_FRONT, $card->id, '/', 'a.png');
        $this->assertSame('A', $file->get_content());
        $this->assertNotFalse(get_file_storage()->get_file(
            $context->id,
            'block_spacedeck',
            card_files::AREA_FRONT,
            $card->id,
            '/sub/',
            'b.png'
        ));

        $html = card_files::rewrite('<img src="@@PLUGINFILE@@/a.png">', $context, card_files::AREA_FRONT, (int)$card->id);
        $this->assertStringContainsString("/pluginfile.php/{$context->id}/block_spacedeck/front/{$card->id}/a.png", $html);
        $this->assertSame('plain', card_files::rewrite('plain', $context, card_files::AREA_FRONT, (int)$card->id));

        deck::delete_cards_where('id = :id', ['id' => (int)$card->id]);
        $this->assertSame(0, $this->count_files($context, (int)$card->id));
        $this->assertSame(1, $this->count_files($context, (int)$other->id));
    }

    /**
     * Teachers see the files of every card, learners only those of cards they may study or vote on.
     *
     * @return void
     */
    public function test_can_see_card_files(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/blocks/spacedeck/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $learner = $generator->create_and_enrol($course, 'student');
        $classmate = $generator->create_and_enrol($course, 'student');
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_HYBRID]);
        $context = context_course::instance((int)$course->id);

        $shared = $deckgen->create_card(['courseid' => $course->id]);
        $hidden = $deckgen->create_card(['courseid' => $course->id, 'status' => deck::STATUS_HIDDEN]);
        $personal = $deckgen->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_QUIZ,
            'ownerid' => $classmate->id, 'creatorid' => 0]);
        $load = fn(\stdClass $card): \stdClass => $DB->get_record('block_spacedeck_cards', ['id' => $card->id]);

        $this->setUser($teacher);
        $this->assertTrue(block_spacedeck_can_see_card_files($load($hidden), $context, (int)$teacher->id));
        $this->setUser($learner);
        $this->assertTrue(block_spacedeck_can_see_card_files($load($shared), $context, (int)$learner->id));
        $this->assertFalse(block_spacedeck_can_see_card_files($load($hidden), $context, (int)$learner->id));
        $this->assertFalse(block_spacedeck_can_see_card_files($load($personal), $context, (int)$learner->id));
        $this->setUser($classmate);
        $this->assertTrue(block_spacedeck_can_see_card_files($load($personal), $context, (int)$classmate->id));

        set_config('enabled', 0, 'block_spacedeck');
        $this->assertFalse(block_spacedeck_can_see_card_files($load($personal), $context, (int)$classmate->id));
    }

    /**
     * During an exam pause only people who manage the deck see card files.
     *
     * @return void
     */
    public function test_no_card_files_while_paused(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/blocks/spacedeck/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $deckgen->create_course_deck((int)$course->id, ['freezenow' => 1]);
        $context = context_course::instance((int)$course->id);
        $id = $deckgen->create_card(['courseid' => $course->id])->id;
        $card = $DB->get_record('block_spacedeck_cards', ['id' => $id], '*', MUST_EXIST);

        $this->setUser($learner);
        $this->assertFalse(block_spacedeck_can_see_card_files($card, $context, (int)$learner->id));
        $this->setUser($teacher);
        $this->assertTrue(block_spacedeck_can_see_card_files($card, $context, (int)$teacher->id));
    }
}
