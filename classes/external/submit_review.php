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
use block_spacedeck\local\deck;
use block_spacedeck\scheduler\fsrs_engine;
use block_spacedeck\scheduler\review_service;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use dml_write_exception;
use invalid_parameter_exception;
use stdClass;

/**
 * Web service recording the learner's rating of a card and returning when it comes back.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submit_review extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT, 'Card rated'),
            'rating' => new external_value(PARAM_INT, 'Rating: 1 Again, 2 Hard, 3 Good, 4 Easy'),
            'responsetimems' => new external_value(
                PARAM_INT,
                'Time from showing the card to the rating, in milliseconds',
                VALUE_DEFAULT,
                0
            ),
            'reps' => new external_value(
                PARAM_INT,
                'Ratings the card had when it was shown, from get_queue. A rating sent again is then recorded once. ' .
                    '-1 records every rating',
                VALUE_DEFAULT,
                -1
            ),
        ]);
    }

    /**
     * Record a rating by the current user.
     *
     * @param int $cardid Card.
     * @param int $rating Rating 1 to 4.
     * @param int $responsetimems Response time in milliseconds.
     * @param int $reps Ratings the card had when it was shown, or -1.
     * @return array
     * @throws invalid_parameter_exception When the rating is not 1 to 4.
     */
    public static function execute(int $cardid, int $rating, int $responsetimems = 0, int $reps = -1): array {
        global $USER;
        [
            'cardid' => $cardid,
            'rating' => $rating,
            'responsetimems' => $responsetimems,
            'reps' => $reps,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cardid' => $cardid,
            'rating' => $rating,
            'responsetimems' => $responsetimems,
            'reps' => $reps,
        ]);
        if ($rating < fsrs_engine::RATING_AGAIN || $rating > fsrs_engine::RATING_EASY) {
            throw new invalid_parameter_exception('The rating must be 1 (Again) to 4 (Easy).');
        }
        $userid = (int)$USER->id;

        [$card, $context] = card_access::load($cardid);
        self::validate_context($context);
        $config = card_access::require_deck($context);
        card_access::require_allowed(card_access::is_studyable($card, $userid, $config));

        $now = time();
        $stored = self::stored_result($userid, $cardid);
        if ($reps >= 0 && $stored && (int)$stored->reps > $reps) {
            // The card was rated since it was shown: the reply was lost and the page sends the rating again.
            $result = $stored;
        } else {
            try {
                $result = review_service::record($card, $userid, $rating, $responsetimems, $now, $config);
            } catch (dml_write_exception $e) {
                // The phone and the computer rated a new card at the same moment. The first rating counts.
                $result = self::stored_result($userid, $cardid);
                if ($result === null) {
                    throw $e;
                }
            }
        }
        $courseid = (int)$card->courseid;
        return [
            'cardid' => $cardid,
            'state' => (string)$result->state,
            'nextdue' => (int)$result->nextdue,
            'scheduleddays' => (float)$result->scheduleddays,
            'stability' => round((float)$result->stability, 4),
            'difficulty' => round((float)$result->difficulty, 4),
            'reps' => (int)$result->reps,
            'lapses' => (int)$result->lapses,
            'duecount' => deck::due_by_course($userid, [$courseid], $now)[$courseid] ?? 0,
        ];
    }

    /**
     * Memory state a learner has for a card, in the form of a new result.
     *
     * @param int $userid Learner.
     * @param int $cardid Card.
     * @return stdClass|null Null when the learner has never rated the card.
     */
    private static function stored_result(int $userid, int $cardid): ?stdClass {
        global $DB;
        $stored = $DB->get_record('block_spacedeck_state', ['userid' => $userid, 'cardid' => $cardid]);
        if (!$stored) {
            return null;
        }
        $stored->scheduleddays = max(0, (int)$stored->nextdue - (int)$stored->lastreview) / DAYSECS;
        return $stored;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cardid' => new external_value(PARAM_INT, 'Card rated'),
            'state' => new external_value(PARAM_ALPHA, 'New state: learning, review or relearning'),
            'nextdue' => new external_value(PARAM_INT, 'When the card comes back'),
            'scheduleddays' => new external_value(PARAM_FLOAT, 'Days until the card comes back'),
            'stability' => new external_value(PARAM_FLOAT, 'Memory stability in days'),
            'difficulty' => new external_value(PARAM_FLOAT, 'Card difficulty for the learner, 1 to 10'),
            'reps' => new external_value(PARAM_INT, 'Ratings given so far'),
            'lapses' => new external_value(PARAM_INT, 'Times forgotten after being learned'),
            'duecount' => new external_value(PARAM_INT, 'Cards still due in the course'),
        ]);
    }
}
