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

use moodle_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(question_xml::class)]
/**
 * Tests for reading Moodle XML question files.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\local\question_xml
 */
final class question_xml_test extends \advanced_testcase {
    /**
     * Cards of the sample file.
     *
     * @return array
     */
    private function sample_cards(): array {
        return (new question_xml())->parse(file_get_contents(__DIR__ . '/../fixtures/questions.xml'));
    }

    /**
     * Every supported question type becomes a card; categories are not counted and essays are reported.
     *
     * @return void
     */
    public function test_parse_types(): void {
        $cards = $this->sample_cards();
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_keys($cards));

        $this->assertStringContainsString('Which organelle makes energy?', $cards[1]['fronthtml']);
        $this->assertStringContainsString('<li><p>Ribosome</p></li>', $cards[1]['fronthtml']);
        $this->assertStringContainsString('Mitochondrion', $cards[1]['backhtml']);
        $this->assertStringNotContainsString('Ribosome', $cards[1]['backhtml']);
        $this->assertStringContainsString('ATP is made there.', $cards[1]['backhtml']);
        $this->assertSame('Biology,Cells', card_importer::clean_tags($cards[1]['tags']));

        $this->assertStringContainsString('The Earth is flat.', $cards[2]['fronthtml']);
        $this->assertStringContainsString(get_string('false', 'qtype_truefalse'), $cards[2]['backhtml']);

        $this->assertStringContainsString('Paris', $cards[3]['backhtml']);
        $this->assertStringNotContainsString('paris city', $cards[3]['backhtml']);

        $this->assertStringContainsString('42 ± 0.5 cm', $cards[4]['backhtml']);

        $this->assertStringContainsString('<li>France</li>', $cards[5]['fronthtml']);
        $this->assertStringContainsString('Italy → <strong>Rome</strong>', $cards[5]['backhtml']);
        $this->assertStringNotContainsString('Berlin', $cards[5]['backhtml']);

        $this->assertSame('The sky is _____ and grass is _____.', $cards[6]['fronthtml']);
        $this->assertStringContainsString(
            'The sky is <strong>blue</strong> and grass is <strong>green</strong>.',
            $cards[6]['backhtml']
        );

        $this->assertSame('Paris is in _____ and pi is _____.', $cards[7]['fronthtml']);
        $this->assertStringContainsString('<strong>France</strong>', $cards[7]['backhtml']);
        $this->assertStringContainsString('<strong>3.14 ± 0.01</strong>', $cards[7]['backhtml']);

        $this->assertArrayHasKey('error', $cards[8]);
        $this->assertStringContainsString('Discuss', $cards[8]['error']);
        $this->assertStringContainsString('essay', $cards[8]['error']);
    }

    /**
     * Only the files a side shows are kept for it.
     *
     * @return void
     */
    public function test_parse_files(): void {
        $cards = $this->sample_cards();
        $this->assertSame(['/cell.png'], array_keys($cards[1]['files'][card_files::AREA_FRONT]));
        $this->assertSame([], $cards[1]['files'][card_files::AREA_BACK]);
        $this->assertStringStartsWith("\x89PNG", $cards[1]['files'][card_files::AREA_FRONT]['/cell.png']);
    }

    /**
     * Files that are not Moodle XML, or that declare entities, are refused.
     *
     * @dataProvider invalid_provider
     * @param string $content File content.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_parse_invalid(string $content): void {
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_xmlinvalid', 'block_spacedeck'));
        (new question_xml())->parse($content);
    }

    /**
     * Invalid files.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'not xml' => ['front,back'],
            'other root' => ['<?xml version="1.0"?><html><body/></html>'],
            'entities' => ['<?xml version="1.0"?><!DOCTYPE quiz [<!ENTITY x "y">]><quiz>&x;</quiz>'],
            'broken' => ['<quiz><question type="truefalse">'],
        ];
    }

    /**
     * Gap questions with a gap that has no choice are not turned into cards.
     *
     * @return void
     */
    public function test_gap_sides_incomplete(): void {
        $this->assertSame(['A [[3]]', ''], question_xml::gap_sides('A [[3]]', [1 => 'x']));
        $this->assertSame(['No gaps', ''], question_xml::gap_sides('No gaps', [1 => 'x']));
    }
}
