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

use block_spacedeck\local\card_access;
use block_spacedeck\local\card_files;
use block_spacedeck\local\deck;
use context_course;
use core_external\external_api;
use core_external\external_format_value;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use core_external\util;

/**
 * Web service listing the cards learners suggested in a course that are still waiting, for classmates to vote on.
 *
 * Authors stay anonymous; the list only tells learners which suggestions are their own.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_suggestions extends external_api {
    /** @var int Most suggestions returned. */
    public const MAX_SUGGESTIONS = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
        ]);
    }

    /**
     * Waiting suggestions. Those the learner can still vote for come first, the most voted ones on top.
     *
     * The list is empty while the deck is paused. Without this order, a course with more suggestions than fit into one list
     * would never show the rest.
     *
     * @param int $courseid Course.
     * @return array
     */
    public static function execute(int $courseid): array {
        global $DB, $USER;
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $context = context_course::instance($courseid);
        self::validate_context($context);
        $config = card_access::require_deck($context);
        $userid = (int)$USER->id;

        $open = in_array(deck::SOURCE_STUDENT, deck::sources_for_mode($config->deckmode), true);
        $frozen = deck::is_frozen($config, time());
        $result = [
            'open' => $open,
            'frozen' => $frozen,
            'promotevotes' => deck::promote_votes(),
            'waiting' => 0,
            'tovote' => 0,
            'cards' => [],
        ];
        if (!$open || $frozen) {
            return $result;
        }
        $result['waiting'] = deck::count_awaiting_approval($courseid);
        $result['tovote'] = deck::count_awaiting_vote($courseid, $userid);
        $sql = "SELECT c.id, c.fronthtml, c.fronthtmlformat, c.backhtml, c.backhtmlformat, c.tags, c.votes, c.creatorid,
                       v.id AS voteid
                  FROM {block_spacedeck_cards} c
             LEFT JOIN {block_spacedeck_votes} v ON v.cardid = c.id AND v.userid = :userid
                 WHERE c.courseid = :courseid
                   AND c.source = :source
                   AND c.status = :pending
              ORDER BY CASE WHEN v.id IS NOT NULL OR c.creatorid = :authorid THEN 1 ELSE 0 END,
                       c.votes DESC, c.timecreated DESC, c.id DESC";
        $records = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'authorid' => $userid,
            'courseid' => $courseid,
            'source' => deck::SOURCE_STUDENT,
            'pending' => deck::STATUS_PENDING,
        ], 0, self::MAX_SUGGESTIONS);

        foreach ($records as $card) {
            [$front, $frontformat] = util::format_text(
                $card->fronthtml,
                (int)$card->fronthtmlformat,
                $context,
                'block_spacedeck',
                card_files::AREA_FRONT,
                (int)$card->id
            );
            [$back, $backformat] = util::format_text(
                $card->backhtml,
                (int)$card->backhtmlformat,
                $context,
                'block_spacedeck',
                card_files::AREA_BACK,
                (int)$card->id
            );
            $tags = deck::split_tags((string)$card->tags);
            $result['cards'][] = [
                'id' => (int)$card->id,
                'fronthtml' => $front,
                'fronthtmlformat' => $frontformat,
                'backhtml' => $back,
                'backhtmlformat' => $backformat,
                'tags' => array_map(
                    fn(string $tag): string => deck::plain_name($tag, $context),
                    $tags
                ),
                'votes' => (int)$card->votes,
                'voted' => !empty($card->voteid),
                'mine' => (int)$card->creatorid === $userid,
            ];
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'open' => new external_value(PARAM_BOOL, 'Whether the deck takes learner cards'),
            'frozen' => new external_value(PARAM_BOOL, 'Whether the deck is paused for an exam, which empties the list'),
            'promotevotes' => new external_value(
                PARAM_INT,
                'Votes that bring a card into the deck, or 0 for teacher approval only'
            ),
            'waiting' => new external_value(PARAM_INT, 'Suggestions waiting in the course, also those beyond the list'),
            'tovote' => new external_value(PARAM_INT, 'Waiting suggestions of others the current user has not voted for'),
            'cards' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Card id'),
                'fronthtml' => new external_value(PARAM_RAW, 'Prompt side, formatted'),
                'fronthtmlformat' => new external_format_value('fronthtml'),
                'backhtml' => new external_value(PARAM_RAW, 'Answer side, formatted'),
                'backhtmlformat' => new external_format_value('backhtml'),
                'tags' => new external_multiple_structure(new external_value(PARAM_RAW, 'Tag, plain text')),
                'votes' => new external_value(PARAM_INT, 'Votes so far'),
                'voted' => new external_value(PARAM_BOOL, 'Whether the current user voted for it'),
                'mine' => new external_value(PARAM_BOOL, 'Whether the current user suggested it'),
            ])),
        ]);
    }
}
