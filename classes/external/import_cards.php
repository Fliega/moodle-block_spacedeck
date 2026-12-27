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

use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;
use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use invalid_parameter_exception;
use moodle_exception;
use stdClass;

/**
 * Web service adding cards to a course deck.
 *
 * Teachers add cards straight to the deck, from a list, from CSV or Anki tab separated text, or from a Moodle XML
 * question file. Learners in a deck
 * that takes learner cards suggest up to ten cards at a time, which wait for approval or for enough votes.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_cards extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course whose deck receives the cards'),
            'cards' => new external_multiple_structure(
                new external_single_structure([
                    'fronthtml' => new external_value(PARAM_RAW, 'Prompt side, HTML'),
                    'backhtml' => new external_value(PARAM_RAW, 'Answer side, HTML'),
                    'tags' => new external_value(PARAM_RAW, 'Comma separated tags', VALUE_DEFAULT, ''),
                    'sectionid' => new external_value(PARAM_INT, 'Linked course section id, or 0', VALUE_DEFAULT, 0),
                ]),
                'Cards to add. Leave empty when sending content',
                VALUE_DEFAULT,
                []
            ),
            'content' => new external_value(
                PARAM_RAW,
                'CSV or tab separated text (front, back, optional tags and section number) or a Moodle XML question file. ' .
                    'Teachers only',
                VALUE_DEFAULT,
                ''
            ),
            'format' => new external_value(
                PARAM_ALPHA,
                'Format of content: ' . implode(', ', card_importer::FORMATS),
                VALUE_DEFAULT,
                card_importer::FORMAT_CSV
            ),
        ]);
    }

    /**
     * Add cards to a course deck.
     *
     * @param int $courseid Course.
     * @param array $cards Cards to add.
     * @param string $content CSV or tab separated text, or Moodle XML.
     * @param string $format Format of the text.
     * @return array
     * @throws invalid_parameter_exception When both or neither of cards and content are given, or the format is unknown.
     * @throws moodle_exception When SpaceDeck is off, the course has no deck, or there are too many cards.
     */
    public static function execute(
        int $courseid,
        array $cards = [],
        string $content = '',
        string $format = card_importer::FORMAT_CSV
    ): array {
        global $USER;
        [
            'courseid' => $courseid,
            'cards' => $cards,
            'content' => $content,
            'format' => $format,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'cards' => $cards,
            'content' => $content,
            'format' => $format,
        ]);
        $context = context_course::instance($courseid);
        self::validate_context($context);
        if (!get_config('block_spacedeck', 'enabled')) {
            throw new moodle_exception('error_disabled', 'block_spacedeck');
        }
        $config = deck::course_config($courseid);
        if ($config === null) {
            throw new moodle_exception('error_nodeck', 'block_spacedeck');
        }
        if (($content === '') === !$cards) {
            throw new invalid_parameter_exception('Send either cards or content.');
        }
        [$source, $status, $max] = self::author_role($context, $config, $content !== '');

        $importer = new card_importer($courseid);
        $cards = $content !== '' ? self::parse_content($importer, $content, $format) :
            array_combine(range(1, count($cards)), $cards);
        if (count($cards) > $max) {
            throw new moodle_exception('error_importtoomany', 'block_spacedeck', '', $max);
        }

        [$valid, $errors] = $importer->check($cards);
        [$valid, $repeated] = $importer->without_repeated($valid, (int)$USER->id, time());
        $errors = array_merge($errors, $repeated);
        if ($status === deck::STATUS_PENDING) {
            self::require_room($courseid, (int)$USER->id, count($valid));
        }
        $ids = $valid ? $importer->save($valid, $source, $status, (int)$USER->id, time()) : [];
        return [
            'created' => count($ids),
            'status' => $status,
            'cardids' => $ids,
            'errors' => $errors,
        ];
    }

    /**
     * Source, status and most cards for the current user: teachers add to the deck, learners suggest.
     *
     * @param context_course $context Course context.
     * @param stdClass $config Resolved deck settings.
     * @param bool $fromtext Whether the cards come from CSV or tab separated text.
     * @return array{0: string, 1: string, 2: int} Source, status and most cards at once.
     * @throws moodle_exception When the deck does not take learner cards.
     */
    private static function author_role(context_course $context, stdClass $config, bool $fromtext): array {
        if (has_capability('block/spacedeck:managecards', $context)) {
            return [deck::SOURCE_CURATED, deck::STATUS_ACTIVE, card_importer::MAX_CARDS];
        }
        require_capability('block/spacedeck:submitcards', $context);
        if ($fromtext) {
            require_capability('block/spacedeck:managecards', $context);
        }
        if (!in_array(deck::SOURCE_STUDENT, deck::sources_for_mode($config->deckmode), true)) {
            throw new moodle_exception('error_nosuggestions', 'block_spacedeck');
        }
        return [deck::SOURCE_STUDENT, deck::STATUS_PENDING, card_importer::MAX_SUGGESTIONS];
    }

    /**
     * Refuse suggestions that would leave a learner with too many cards waiting for approval in a course.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @param int $new Number of cards to add.
     * @return void
     * @throws moodle_exception When there would be too many.
     */
    private static function require_room(int $courseid, int $userid, int $new): void {
        global $DB;
        $waiting = $DB->count_records('block_spacedeck_cards', [
            'courseid' => $courseid,
            'source' => deck::SOURCE_STUDENT,
            'status' => deck::STATUS_PENDING,
            'creatorid' => $userid,
        ]);
        if ($new && $waiting + $new > card_importer::MAX_WAITING_SUGGESTIONS) {
            $limit = card_importer::MAX_WAITING_SUGGESTIONS;
            throw new moodle_exception('error_toomanywaiting', 'block_spacedeck', '', $limit);
        }
    }

    /**
     * Cards from CSV, tab separated text or Moodle XML, after checking the format and size.
     *
     * @param card_importer $importer Importer of the course.
     * @param string $content Text.
     * @param string $format Format of the text.
     * @return array[] Cards keyed by record number.
     * @throws invalid_parameter_exception When the format is unknown.
     * @throws moodle_exception When the text is too large, or not a Moodle XML question file in that format.
     */
    private static function parse_content(card_importer $importer, string $content, string $format): array {
        if (!in_array($format, card_importer::FORMATS, true)) {
            throw new invalid_parameter_exception('Unknown format.');
        }
        if (strlen($content) > card_importer::max_bytes($format)) {
            $limit = display_size(card_importer::max_bytes($format));
            throw new moodle_exception('error_importtoolarge', 'block_spacedeck', '', $limit);
        }
        return $importer->parse($content, $format);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'created' => new external_value(PARAM_INT, 'Cards added'),
            'status' => new external_value(PARAM_ALPHA, 'Status of the new cards: active, or pending for suggestions'),
            'cardids' => new external_multiple_structure(new external_value(PARAM_INT, 'New card id')),
            'errors' => new external_multiple_structure(new external_single_structure([
                'row' => new external_value(PARAM_INT, 'Row of the card in the list or file, counting from 1'),
                'message' => new external_value(PARAM_RAW, 'Why the card was skipped'),
            ])),
        ]);
    }
}
