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

use block_spacedeck\event\card_created;
use context_course;
use core_text;
use stdClass;

/**
 * Checks and saves new cards, from a list, from CSV and tab separated text such as an Anki export, from Moodle XML
 * question files and from the question bank.
 *
 * Text files have one card a row: front, back, then optional tags and the course section number. A first row whose
 * first cell is "front" or "question" is a heading and is skipped, as are Anki header lines starting with "#".
 * Moodle XML files have one card a question, see {@see question_xml}.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_importer {
    /** @var string Comma separated values. */
    public const FORMAT_CSV = 'csv';

    /** @var string Tab separated values, as exported by Anki. */
    public const FORMAT_TSV = 'tsv';

    /** @var string Moodle XML question file. */
    public const FORMAT_XML = 'xml';

    /** @var string[] Formats of import files. */
    public const FORMATS = [self::FORMAT_CSV, self::FORMAT_TSV, self::FORMAT_XML];

    /** @var int Longest card side, in characters. */
    public const MAX_SIDE_LENGTH = 20000;

    /** @var int Longest import text, in bytes. */
    public const MAX_CONTENT_BYTES = 2097152;

    /** @var int Largest Moodle XML file, in bytes, as pictures come inside it. */
    public const MAX_XML_BYTES = 6291456;

    /** @var int Most cards a teacher can import at once. */
    public const MAX_CARDS = 500;

    /** @var int Most cards a learner can suggest at once. */
    public const MAX_SUGGESTIONS = 10;

    /** @var int Most suggestions of one learner that can wait for approval in a course. */
    public const MAX_WAITING_SUGGESTIONS = 50;

    /** @var int Course this importer adds cards to. */
    private int $courseid;

    /** @var array<int, int> Section ids of the course keyed by section number. */
    private array $sections;

    /**
     * Importer for one course.
     *
     * @param int $courseid Course.
     */
    public function __construct(int $courseid) {
        global $DB;
        $this->courseid = $courseid;
        $this->sections = [];
        foreach ($DB->get_records('course_sections', ['course' => $courseid], 'section', 'id, section') as $section) {
            $this->sections[(int)$section->section] = (int)$section->id;
        }
    }

    /**
     * Largest import file of a format, in bytes.
     *
     * @param string $format One of FORMATS.
     * @return int
     */
    public static function max_bytes(string $format): int {
        return $format === self::FORMAT_XML ? self::MAX_XML_BYTES : self::MAX_CONTENT_BYTES;
    }

    /**
     * Turn CSV, tab separated text or Moodle XML into cards, ready for {@see check()}.
     *
     * @param string $content File content.
     * @param string $format One of FORMATS.
     * @return array<int, array> Cards keyed by record or question number, counting from 1, each with fronthtml,
     *     backhtml, tags and sectionid, and for Moodle XML files; or with error when the record cannot become a card.
     */
    public function parse(string $content, string $format): array {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if ($format === self::FORMAT_XML) {
            return (new question_xml())->parse($content);
        }
        $delimiter = $format === self::FORMAT_TSV ? "\t" : ',';
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $cards = [];
        $record = 0;
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $record++;
            if (self::is_skipped_row($row, $record === 1)) {
                continue;
            }
            $section = trim((string)($row[3] ?? ''));
            $cards[$record] = [
                'fronthtml' => self::plain_to_html((string)($row[0] ?? '')),
                'backhtml' => self::plain_to_html((string)($row[1] ?? '')),
                'tags' => (string)($row[2] ?? ''),
                'sectionid' => $section !== '' && ctype_digit($section) ? ($this->sections[(int)$section] ?? -1) : 0,
            ];
        }
        fclose($handle);
        return $cards;
    }

    /**
     * Check cards and clean their values.
     *
     * Cards may also carry files for each side (file content keyed by path, under front and back), the question they
     * come from, and an error found while reading them, which skips the card with that message.
     *
     * @param array[] $cards Cards keyed by row number, with fronthtml, backhtml, tags and sectionid.
     * @return array{0: array<int, stdClass>, 1: array<int, array>} Valid cards and errors (row and message), both
     *     keyed in input order.
     */
    public function check(array $cards): array {
        $valid = [];
        $errors = [];
        foreach ($cards as $row => $card) {
            if (isset($card['error'])) {
                $errors[] = ['row' => (int)$row, 'message' => (string)$card['error']];
                continue;
            }
            $front = trim((string)($card['fronthtml'] ?? ''));
            $back = trim((string)($card['backhtml'] ?? ''));
            $sectionid = (int)($card['sectionid'] ?? 0);
            $error = $this->find_error($front, $back, $sectionid);
            if ($error !== null) {
                $errors[] = ['row' => (int)$row, 'message' => get_string($error, 'block_spacedeck', self::MAX_SIDE_LENGTH)];
                continue;
            }
            $valid[(int)$row] = (object)[
                'fronthtml' => $front,
                'backhtml' => $back,
                'tags' => self::clean_tags((string)($card['tags'] ?? '')),
                'sectionid' => $sectionid ?: null,
                'questionid' => empty($card['questionid']) ? null : (int)$card['questionid'],
                'files' => $card['files'] ?? [],
            ];
        }
        return [$valid, $errors];
    }

    /**
     * What is wrong with a card, if anything.
     *
     * @param string $front Prompt side.
     * @param string $back Answer side.
     * @param int $sectionid Section id, 0 for none, or -1 for a section number the course does not have.
     * @return string|null Language string of the problem, or null when the card is fine.
     */
    private function find_error(string $front, string $back, int $sectionid): ?string {
        if (self::is_blank($front)) {
            return 'error_importnofront';
        }
        if (self::is_blank($back)) {
            return 'error_importnoback';
        }
        if (core_text::strlen($front) > self::MAX_SIDE_LENGTH || core_text::strlen($back) > self::MAX_SIDE_LENGTH) {
            return 'error_importtoolong';
        }
        if ($sectionid !== 0 && !in_array($sectionid, $this->sections, true)) {
            return 'error_importsection';
        }
        return null;
    }

    /**
     * Whether a card side shows nothing: no text and no picture, sound or video.
     *
     * @param string $html Card side.
     * @return bool
     */
    private static function is_blank(string $html): bool {
        return trim(html_to_text($html, 0, false)) === '' && !preg_match('/<(img|audio|video)\b/i', $html);
    }

    /**
     * Whether a row of a text file holds no card: a blank line, an Anki header line or a heading row.
     *
     * @param array $row Cells of the row.
     * @param bool $isfirst Whether it is the first row.
     * @return bool
     */
    private static function is_skipped_row(array $row, bool $isfirst): bool {
        $first = trim((string)($row[0] ?? ''));
        if ($row === [null] || ($first !== '' && $first[0] === '#' && count($row) === 1)) {
            return true;
        }
        return $isfirst && in_array(core_text::strtolower($first), ['front', 'question', 'prompt'], true);
    }

    /**
     * Leave out cards that the same person has added to the deck within the last hour.
     *
     * An import whose reply was lost is often sent again although the cards are there.
     *
     * @param stdClass[] $cards Valid cards from {@see check()}, keyed by row.
     * @param int $userid Person who adds the cards.
     * @param int $now Current time.
     * @return array{0: stdClass[], 1: array[]} Cards to add, and rows left out with their message.
     */
    public function without_repeated(array $cards, int $userid, int $now): array {
        global $DB;
        $known = [];
        $recent = $DB->get_recordset_select(
            'block_spacedeck_cards',
            'courseid = :courseid AND creatorid = :userid AND timecreated > :since',
            ['courseid' => $this->courseid, 'userid' => $userid, 'since' => $now - HOURSECS],
            '',
            'id, fronthtml, backhtml'
        );
        foreach ($recent as $card) {
            $known[sha1($card->fronthtml . "\0" . $card->backhtml)] = true;
        }
        $recent->close();
        $errors = [];
        foreach ($cards as $row => $card) {
            if (isset($known[sha1($card->fronthtml . "\0" . $card->backhtml)])) {
                $errors[] = ['row' => (int)$row, 'message' => get_string('error_importrepeated', 'block_spacedeck')];
                unset($cards[$row]);
            }
        }
        return [$cards, $errors];
    }

    /**
     * Save checked cards and trigger their events.
     *
     * @param stdClass[] $cards Cards from {@see check()}.
     * @param string $source deck::SOURCE_CURATED or deck::SOURCE_STUDENT.
     * @param string $status deck::STATUS_ACTIVE or deck::STATUS_PENDING.
     * @param int $userid Author.
     * @param int $now Current time.
     * @return int[] Ids of the new cards, in input order.
     */
    public function save(array $cards, string $source, string $status, int $userid, int $now): array {
        global $DB;
        $ids = [];
        $questionids = [];
        $context = context_course::instance($this->courseid);
        $transaction = $DB->start_delegated_transaction();
        foreach ($cards as $card) {
            $id = (int)$DB->insert_record('block_spacedeck_cards', (object)[
                'courseid' => $this->courseid,
                'sectionid' => $card->sectionid,
                'questionid' => $card->questionid ?? null,
                'source' => $source,
                'creatorid' => $userid,
                'fronthtml' => $card->fronthtml,
                'fronthtmlformat' => FORMAT_HTML,
                'backhtml' => $card->backhtml,
                'backhtmlformat' => FORMAT_HTML,
                'tags' => $card->tags,
                'status' => $status,
                'votes' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
            self::save_files($context, $id, $card->files ?? []);
            $ids[] = $id;
            $questionids[$id] = (int)($card->questionid ?? 0);
        }
        $transaction->allow_commit();

        foreach ($ids as $id) {
            card_created::create([
                'context' => $context,
                'objectid' => $id,
                'userid' => $userid,
                'other' => ['source' => $source, 'questionid' => $questionids[$id], 'automatic' => false],
            ])->trigger();
        }
        return $ids;
    }

    /**
     * Store the files of a new card.
     *
     * @param context_course $context Course context.
     * @param int $cardid Card.
     * @param array $files Per side (card_files::AREA_FRONT, card_files::AREA_BACK): file content keyed by path, or a
     *     stored file area to copy (contextid, component, filearea and itemid) under the key "copy".
     * @return void
     */
    private static function save_files(context_course $context, int $cardid, array $files): void {
        foreach (card_files::AREAS as $area) {
            $side = $files[$area] ?? [];
            if (isset($side['copy'])) {
                card_files::copy($context, $cardid, $area, $side['copy']);
                unset($side['copy']);
            }
            if ($side) {
                card_files::add($context, $cardid, $area, $side);
            }
        }
    }

    /**
     * Comma separated tags without empty or repeated entries, at most 255 characters.
     *
     * @param string $tags Raw tags, separated by commas or spaces as in Anki.
     * @return string
     */
    public static function clean_tags(string $tags): string {
        $separator = str_contains($tags, ',') ? ',' : ' ';
        $clean = [];
        foreach (explode($separator, $tags) as $tag) {
            $tag = core_text::substr(self::clean_tag(trim((string)preg_replace('/\s+/u', ' ', fix_utf8($tag)))), 0, 50);
            $key = core_text::strtolower($tag);
            if ($tag !== '' && !isset($clean[$key])) {
                $clean[$key] = $tag;
            }
        }
        $clean = array_values($clean);
        $joined = implode(',', $clean);
        while (core_text::strlen($joined) > 255 && $clean) {
            array_pop($clean);
            $joined = implode(',', $clean);
        }
        return $joined;
    }

    /**
     * Take the HTML out of a tag. A sign as in "p<0.05" is no HTML, although strip_tags() would cut the text there.
     *
     * @param string $tag Tag as typed.
     * @return string
     */
    private static function clean_tag(string $tag): string {
        if (preg_match('~<(span|lang)\b[^>]*\blang=~i', $tag)) {
            return clean_param($tag, PARAM_TEXT);
        }
        return trim((string)preg_replace('~</?[a-z][^<>]*>~i', '', $tag));
    }

    /**
     * HTML for a cell of an import file: HTML stays as it is, plain text keeps its line breaks.
     *
     * @param string $text Cell text.
     * @return string
     */
    private static function plain_to_html(string $text): string {
        $text = trim($text);
        // Text such as "p<0.05" or "n<30" has no tag, although strip_tags() would cut it there.
        if (!preg_match('~</?[a-z][^<>]*>|<!--~i', $text)) {
            return nl2br(s($text), false);
        }
        return $text;
    }
}
