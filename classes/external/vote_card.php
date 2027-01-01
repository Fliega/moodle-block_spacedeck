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

use block_spacedeck\event\card_voted;
use block_spacedeck\local\card_access;
use block_spacedeck\local\deck;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use dml_write_exception;
use moodle_exception;

/**
 * Web service adding or taking back a learner's vote for a card suggested by a classmate.
 *
 * A suggestion joins the course deck when a teacher approves it or, if the site allows, once it has enough votes.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vote_card extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT, 'Suggested card'),
            'vote' => new external_value(PARAM_BOOL, 'True to vote, false to take the vote back', VALUE_DEFAULT, true),
        ]);
    }

    /**
     * Add or take back a vote.
     *
     * @param int $cardid Card.
     * @param bool $vote Whether to vote.
     * @return array
     * @throws moodle_exception When the deck is paused or the card is the learner's own suggestion.
     */
    public static function execute(int $cardid, bool $vote = true): array {
        global $DB, $USER;
        ['cardid' => $cardid, 'vote' => $vote] = self::validate_parameters(
            self::execute_parameters(),
            ['cardid' => $cardid, 'vote' => $vote]
        );
        $userid = (int)$USER->id;

        [$card, $context] = card_access::load($cardid);
        self::validate_context($context);
        $config = card_access::require_deck($context);
        card_access::require_allowed(card_access::is_votable($card, $config));
        $now = time();
        if (deck::is_frozen($config, $now)) {
            throw new moodle_exception('error_deckpaused', 'block_spacedeck');
        }
        if ((int)$card->creatorid === $userid) {
            throw new moodle_exception('error_ownvote', 'block_spacedeck');
        }

        $changed = self::apply_vote($cardid, $userid, $vote, $now);

        $votes = $DB->count_records('block_spacedeck_votes', ['cardid' => $cardid]);
        $DB->set_field('block_spacedeck_cards', 'votes', $votes, ['id' => $cardid]);
        $threshold = deck::promote_votes();
        $promoted = $card->status === deck::STATUS_PENDING && $threshold > 0 && $votes >= $threshold
            && deck::promote_suggestion($cardid, $now);

        if ($changed) {
            card_voted::create([
                'context' => $context,
                'objectid' => $cardid,
                'other' => ['vote' => $vote, 'promoted' => $promoted],
            ])->trigger();
        }
        return [
            'cardid' => $cardid,
            'voted' => $vote,
            'votes' => $votes,
            'status' => $promoted ? deck::STATUS_ACTIVE : (string)$card->status,
        ];
    }

    /**
     * Store or remove the learner's vote.
     *
     * @param int $cardid Card.
     * @param int $userid Learner.
     * @param bool $vote Whether the learner votes for the card.
     * @param int $now Current time.
     * @return bool Whether anything changed.
     */
    private static function apply_vote(int $cardid, int $userid, bool $vote, int $now): bool {
        global $DB;
        $where = ['cardid' => $cardid, 'userid' => $userid];
        $existing = $DB->record_exists('block_spacedeck_votes', $where);
        if (!$vote) {
            if ($existing) {
                $DB->delete_records('block_spacedeck_votes', $where);
            }
            return $existing;
        }
        if ($existing) {
            return false;
        }
        try {
            $DB->insert_record('block_spacedeck_votes', (object)($where + ['timecreated' => $now]));
            return true;
        } catch (dml_write_exception $e) {
            // A second click got there first: the vote is already counted.
            return false;
        }
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cardid' => new external_value(PARAM_INT, 'Card'),
            'voted' => new external_value(PARAM_BOOL, 'Whether the learner now votes for the card'),
            'votes' => new external_value(PARAM_INT, 'Votes the card has'),
            'status' => new external_value(PARAM_ALPHA, 'Card status: pending, or active once in the course deck'),
        ]);
    }
}
