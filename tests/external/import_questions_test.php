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

use block_spacedeck\local\card_files;
use block_spacedeck\local\deck;
use block_spacedeck\local\question_bank_import;
use context_course;
use context_module;
use core_external\external_api;
use moodle_exception;
use required_capability_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(import_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(question_bank_import::class)]
/**
 * Tests for turning question bank categories into cards.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\external\import_questions
 * @covers     \block_spacedeck\local\question_bank_import
 */
final class import_questions_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Editing teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Question category in a quiz of the course. */
    private \stdClass $category;

    /** @var \core_question_generator Question generator. */
    private \core_question_generator $questions;

    /**
     * Course with a deck and a quiz whose question bank has a category.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$this->course->id);
        $quiz = $generator->create_module('quiz', ['course' => $this->course->id]);
        $this->questions = $generator->get_plugin_generator('core_question');
        $this->category = $this->questions->create_question_category([
            'contextid' => context_module::instance((int)$quiz->cmid)->id,
            'name' => 'Week 1',
        ]);
    }

    /**
     * Call the service and clean the result.
     *
     * @param int $categoryid Category.
     * @param bool $subcategories Whether to include subcategories.
     * @param string $tags Tags for every card.
     * @return array
     */
    private function call(int $categoryid, bool $subcategories = false, string $tags = ''): array {
        return external_api::clean_returnvalue(
            import_questions::execute_returns(),
            import_questions::execute((int)$this->course->id, $categoryid, $subcategories, $tags)
        );
    }

    /**
     * Questions become shared cards with the right answer on the back; essays are skipped, reruns add nothing twice.
     *
     * @return void
     */
    public function test_import_and_rerun(): void {
        global $DB;
        $mc = $this->questions->create_question('multichoice', 'one_of_four', ['category' => $this->category->id]);
        $tf = $this->questions->create_question('truefalse', null, ['category' => $this->category->id]);
        $this->questions->create_question('essay', null, ['category' => $this->category->id, 'name' => 'Long essay']);
        \core_tag_tag::set_item_tags('core_question', 'question', (int)$tf->id, \context::instance_by_id(
            (int)$this->category->contextid
        ), ['Logic']);

        $this->setUser($this->teacher);
        $result = $this->call((int)$this->category->id, false, 'Week 1');

        $this->assertSame(2, $result['created']);
        $this->assertSame(0, $result['existing']);
        $this->assertSame(0, $result['remaining']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('Long essay', $result['errors'][0]['message']);

        $card = $DB->get_record('block_spacedeck_cards', ['questionid' => $mc->id], '*', MUST_EXIST);
        $this->assertSame(deck::SOURCE_CURATED, $card->source);
        $this->assertSame(deck::STATUS_ACTIVE, $card->status);
        $this->assertNull($card->ownerid);
        $this->assertStringContainsString('<li>Two</li>', $card->fronthtml);
        $this->assertStringContainsString('One', $card->backhtml);
        $this->assertSame('Week 1', $card->tags);
        $truefalse = $DB->get_record('block_spacedeck_cards', ['questionid' => $tf->id], '*', MUST_EXIST);
        $this->assertSame('Week 1,Logic', $truefalse->tags);

        $this->questions->update_question($mc, null, ['name' => 'Edited']);
        $again = $this->call((int)$this->category->id);
        $this->assertSame(0, $again['created']);
        $this->assertSame(2, $again['existing']);
    }

    /**
     * Subcategories are included on request and long runs stop at the most cards, leaving the rest for later.
     *
     * @return void
     */
    public function test_subcategories_and_limit(): void {
        $sub = $this->questions->create_question_category([
            'contextid' => $this->category->contextid,
            'parent' => $this->category->id,
            'name' => 'Week 1b',
        ]);
        $this->questions->create_question('truefalse', null, ['category' => $this->category->id]);
        $this->questions->create_question('shortanswer', null, ['category' => $sub->id]);
        $this->questions->create_question('numerical', null, ['category' => $sub->id]);

        $this->setUser($this->teacher);
        $this->assertSame(1, $this->call((int)$this->category->id)['created']);

        $import = new question_bank_import((int)$this->course->id);
        [$cards, $existing, $left] = $import->convert((int)$this->category->id, true, '', 1);
        $this->assertCount(1, $cards);
        $this->assertSame(1, $existing);
        $this->assertSame(1, $left);

        $names = array_column($import->categories(), 'count', 'name');
        $this->assertSame(1, $names['Week 1']);
        $this->assertSame(2, $names['Week 1 / Week 1b']);
    }

    /**
     * Pictures of the question text are copied to the card.
     *
     * @return void
     */
    public function test_files_copied(): void {
        global $DB;
        $question = $this->questions->create_question('truefalse', null, [
            'category' => $this->category->id,
            'questiontext' => [
                'text' => '<p>Is this a cell? <img src="@@PLUGINFILE@@/cell.png" alt=""></p>',
                'format' => FORMAT_HTML,
            ],
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $this->category->contextid,
            'component' => 'question',
            'filearea' => 'questiontext',
            'itemid' => $question->id,
            'filepath' => '/',
            'filename' => 'cell.png',
        ], 'picture');

        $this->setUser($this->teacher);
        $cardid = $this->call((int)$this->category->id)['cardids'][0];

        $card = $DB->get_record('block_spacedeck_cards', ['id' => $cardid], '*', MUST_EXIST);
        $this->assertStringContainsString('@@PLUGINFILE@@/cell.png', $card->fronthtml);
        $context = context_course::instance((int)$this->course->id);
        $file = get_file_storage()->get_file($context->id, 'block_spacedeck', card_files::AREA_FRONT, $cardid, '/', 'cell.png');
        $this->assertNotFalse($file);
        $this->assertSame('picture', $file->get_content());

        $queue = external_api::clean_returnvalue(get_queue::execute_returns(), get_queue::execute((int)$this->course->id));
        $this->assertStringContainsString(
            '/pluginfile.php/' . $context->id . '/block_spacedeck/front/' . $cardid . '/cell.png',
            $queue['cards'][0]['fronthtml']
        );
    }

    /**
     * Learners cannot import, and categories of other courses are out of reach.
     *
     * @return void
     */
    public function test_access(): void {
        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        try {
            $this->call((int)$this->category->id);
            $this->fail('Learners must not import questions.');
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $other = $generator->create_course();
        $otherquiz = $generator->create_module('quiz', ['course' => $other->id]);
        $othercategory = $this->questions->create_question_category([
            'contextid' => context_module::instance((int)$otherquiz->cmid)->id,
        ]);
        $this->setUser($this->teacher);
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_nocategory', 'block_spacedeck'));
        $this->call((int)$othercategory->id);
    }

    /**
     * A question that cannot become a card is named as the teacher wrote it.
     *
     * @return void
     */
    public function test_skipped_question_is_named(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);
        $questions = $generator->get_plugin_generator('core_question');
        $context = \context_module::instance($generator->create_module('quiz', ['course' => $course->id])->cmid);
        $category = $questions->create_question_category(['contextid' => $context->id]);
        $questions->create_question('essay', null, ['category' => $category->id, 'name' => 'Discuss A & B with p<0.05']);
        $result = import_questions::execute((int)$course->id, (int)$category->id);
        $this->assertSame(0, $result['created']);
        $this->assertStringStartsWith('Discuss A & B with p<0.05: ', $result['errors'][0]['message']);
    }
}
