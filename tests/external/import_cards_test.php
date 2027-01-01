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
use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;
use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(import_cards::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(card_importer::class)]
/**
 * Tests for adding and suggesting cards.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\external\import_cards
 * @covers     \block_spacedeck\local\card_importer
 */
final class import_cards_test extends \advanced_testcase {
    /**
     * Call the service and clean the result.
     *
     * @param int $courseid Course.
     * @param array $cards Cards.
     * @param string $content Text to import.
     * @param string $format Text format.
     * @return array
     */
    private function call(int $courseid, array $cards = [], string $content = '', string $format = 'csv'): array {
        return external_api::clean_returnvalue(
            import_cards::execute_returns(),
            import_cards::execute($courseid, $cards, $content, $format)
        );
    }

    /**
     * An import that is sent again, because the reply to the first one was lost, adds no card twice.
     *
     * @return void
     */
    public function test_repeated_import(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $colleague = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);

        $this->setUser($teacher);
        $first = $this->call((int)$course->id, [], "one,1\ntwo,2");
        $this->assertSame(2, $first['created']);
        $result = $this->call((int)$course->id, [], "one,1\ntwo,2\ntwo,3");
        $this->assertSame(1, $result['created']);
        $this->assertSame([1, 2], array_column($result['errors'], 'row'));
        $this->assertSame(3, $DB->count_records('block_spacedeck_cards', ['courseid' => $course->id]));

        // Others, and the same person later, may add the same card on purpose.
        $DB->set_field('block_spacedeck_cards', 'timecreated', time() - DAYSECS, ['id' => $first['cardids'][0]]);
        $this->assertSame(1, $this->call((int)$course->id, [], "one,1\ntwo,2")['created']);
        $this->setUser($colleague);
        $this->assertSame(2, $this->call((int)$course->id, [], "one,1\ntwo,2")['created']);
    }

    /**
     * A teacher imports CSV: the heading is skipped, plain text is escaped, sections map by number, bad rows reported.
     *
     * @return void
     */
    public function test_teacher_csv(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 3]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);
        $section2 = $DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 2]);

        $csv = "Front,Back,Tags,Section\n" .
            "\"What is 2 < 3?\",\"True\nalways\",\"maths, logic, Maths\",2\n" .
            ",Missing front,,\n" .
            "<b>Bold</b>,Back,,9\n" .
            "Capital of France,Paris,,\n";
        $this->setUser($teacher);
        $result = $this->call((int)$course->id, [], $csv);

        $this->assertSame(2, $result['created']);
        $this->assertSame(deck::STATUS_ACTIVE, $result['status']);
        $this->assertSame([3, 4], array_column($result['errors'], 'row'));
        $first = $DB->get_record('block_spacedeck_cards', ['id' => $result['cardids'][0]], '*', MUST_EXIST);
        $this->assertSame('What is 2 &lt; 3?', $first->fronthtml);
        $this->assertSame("True<br>\nalways", $first->backhtml);
        $this->assertSame('maths,logic', $first->tags);
        $this->assertEquals($section2, $first->sectionid);
        $this->assertSame(deck::SOURCE_CURATED, $first->source);
        $this->assertEquals($teacher->id, $first->creatorid);
    }

    /**
     * A "<" in front of a number or a letter is text, not the start of a tag.
     *
     * @return void
     */
    public function test_less_than_sign_without_space(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);

        $this->setUser($teacher);
        $result = $this->call((int)$course->id, [], "\"Is p<0.05 significant, with n<30?\",x<y,\"p<0.05, tests\"\n");
        $this->assertSame([], $result['errors']);
        $card = $DB->get_record('block_spacedeck_cards', ['id' => $result['cardids'][0]], '*', MUST_EXIST);
        $this->assertSame('Is p&lt;0.05 significant, with n&lt;30?', $card->fronthtml);
        $this->assertSame('x&lt;y', $card->backhtml);
        $this->assertStringContainsString('significant, with n&lt;30?', format_text($card->fronthtml, FORMAT_HTML));

        // The tag of a single card is shortened like that of an import, and does not stop it.
        $result = $this->call((int)$course->id, [['fronthtml' => 'a', 'backhtml' => 'b', 'tags' => 'p<0.05']]);
        $this->assertSame(1, $result['created']);
    }

    /**
     * Anki text: header lines are skipped and space separated tags are kept.
     *
     * @return void
     */
    public function test_teacher_tsv(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);

        $tsv = "#separator:tab\n#html:true\nhola\thello\tspanish greetings\n";
        $this->setUser($teacher);
        $result = $this->call((int)$course->id, [], $tsv, 'tsv');
        $this->assertSame(1, $result['created']);
        $card = $DB->get_record('block_spacedeck_cards', ['id' => $result['cardids'][0]], '*', MUST_EXIST);
        $this->assertSame('hola', $card->fronthtml);
        $this->assertSame('spanish,greetings', $card->tags);
    }

    /**
     * A teacher imports a Moodle XML file: each question becomes a card with its pictures, unsupported ones are reported.
     *
     * @return void
     */
    public function test_teacher_xml(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);

        $this->setUser($teacher);
        $result = $this->call((int)$course->id, [], file_get_contents(__DIR__ . '/../fixtures/questions.xml'), 'xml');

        $this->assertSame(7, $result['created']);
        $this->assertSame([8], array_column($result['errors'], 'row'));
        $card = $DB->get_record('block_spacedeck_cards', ['id' => $result['cardids'][0]], '*', MUST_EXIST);
        $this->assertSame('Biology,Cells', $card->tags);
        $this->assertNull($card->questionid);
        $context = \context_course::instance((int)$course->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'block_spacedeck', card_files::AREA_FRONT, $card->id, 'id', false);
        $this->assertSame(['cell.png'], array_values(array_map(fn($file) => $file->get_filename(), $files)));
    }

    /**
     * A file that is not Moodle XML is refused as a whole.
     *
     * @return void
     */
    public function test_teacher_xml_invalid(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);

        $this->setUser($teacher);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_xmlinvalid', 'block_spacedeck'));
        $this->call((int)$course->id, [], "front,back\n", 'xml');
    }

    /**
     * Learners suggest cards in a deck that takes them; the cards wait for approval.
     *
     * @return void
     */
    public function test_learner_suggestions(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_COLLABORATIVE]);

        $this->setUser($learner);
        $result = $this->call((int)$course->id, [['fronthtml' => 'Q', 'backhtml' => 'A']]);
        $this->assertSame(1, $result['created']);
        $this->assertSame(deck::STATUS_PENDING, $result['status']);

        $toomany = array_fill(0, card_importer::MAX_SUGGESTIONS + 1, ['fronthtml' => 'Q', 'backhtml' => 'A']);
        try {
            $this->call((int)$course->id, $toomany);
            $this->fail('Too many suggestions must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_importtoomany', $e->errorcode);
        }

        $this->expectException(\required_capability_exception::class);
        $this->call((int)$course->id, [], "Q,A\n");
    }

    /**
     * Learners cannot suggest cards when the deck does not take learner cards.
     *
     * @return void
     */
    public function test_learner_refused_in_hybrid(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);
        $this->setUser($learner);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_nosuggestions', 'block_spacedeck'));
        $this->call((int)$course->id, [['fronthtml' => 'Q', 'backhtml' => 'A']]);
    }

    /**
     * Only a limited number of suggestions of one learner can wait in a course.
     *
     * @return void
     */
    public function test_learner_waiting_limit(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course();
        $learner = $generator->create_and_enrol($course, 'student');
        $classmate = $generator->create_and_enrol($course, 'student');
        $deckgen->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_COLLABORATIVE]);
        for ($i = 1; $i < card_importer::MAX_WAITING_SUGGESTIONS; $i++) {
            $deckgen->create_card([
                'courseid' => $course->id,
                'source' => deck::SOURCE_STUDENT,
                'status' => deck::STATUS_PENDING,
                'creatorid' => $learner->id,
            ]);
        }
        $card = ['fronthtml' => 'Q', 'backhtml' => 'A'];
        $mine = ['courseid' => $course->id, 'creatorid' => $learner->id];

        $this->setUser($learner);
        try {
            $this->call((int)$course->id, [$card, $card]);
            $this->fail('Suggestions above the limit must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_toomanywaiting', $e->errorcode);
        }
        $this->assertSame(card_importer::MAX_WAITING_SUGGESTIONS - 1, $DB->count_records('block_spacedeck_cards', $mine));
        $this->assertSame(1, $this->call((int)$course->id, [$card])['created']);

        $this->setUser($classmate);
        $this->assertSame(1, $this->call((int)$course->id, [$card])['created']);
    }

    /**
     * Tags keep signs such as "<" and lose HTML.
     *
     * @return void
     */
    public function test_tags_with_signs(): void {
        $this->assertSame('p<0.05,A & B,Bold', card_importer::clean_tags(' p<0.05 , A & B,<b>Bold</b>,bold,<i></i>'));
        $this->assertSame('n<30,n>30', card_importer::clean_tags('n<30 n>30'));
    }
}
