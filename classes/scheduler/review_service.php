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

namespace block_spacedeck\scheduler;

use block_spacedeck\event\card_reviewed;
use block_spacedeck\local\deck;
use context_course;
use moodle_exception;
use stdClass;

/**
 * Records ratings: updates the learner's memory state, writes the review log and triggers the event.
 *
 * Capability and ownership checks belong to the caller.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_service {
    /** @var int Longest response time kept in the log, in milliseconds. */
    private const MAX_RESPONSE_MS = 3600000;

    /**
     * Record one rating of a card by a learner.
     *
     * @param stdClass $card Card record.
     * @param int $userid Learner.
     * @param int $rating Rating 1 (Again) to 4 (Easy).
     * @param int $responsetimems Time from showing the card to the rating, in milliseconds.
     * @param int $now Time of the rating.
     * @param stdClass $config Resolved course deck settings from {@see deck::resolve_config()}.
     * @return stdClass New memory state, with elapseddays and scheduleddays.
     * @throws moodle_exception When the deck is paused.
     */
    public static function record(
        stdClass $card,
        int $userid,
        int $rating,
        int $responsetimems,
        int $now,
        stdClass $config
    ): stdClass {
        global $DB;

        if (deck::is_frozen($config, $now)) {
            throw new moodle_exception('error_deckpaused', 'block_spacedeck');
        }
        $engine = new fsrs_engine((float)$config->targetretention);
        $cardid = (int)$card->id;
        $previous = $DB->get_record('block_spacedeck_state', ['userid' => $userid, 'cardid' => $cardid]) ?: null;
        $result = $engine->review($previous, $rating, $now, (int)$config->examdate);

        $transaction = $DB->start_delegated_transaction();
        try {
            $result->id = self::save_state($previous, $result, $userid, $cardid, $now);
            $DB->insert_record('block_spacedeck_logs', (object)[
                'userid' => $userid,
                'cardid' => $cardid,
                'courseid' => (int)$card->courseid,
                'rating' => $rating,
                'state' => $previous ? (string)$previous->state : fsrs_engine::STATE_NEW,
                'elapseddays' => $result->elapseddays,
                'scheduleddays' => $result->scheduleddays,
                'responsetimems' => min(self::MAX_RESPONSE_MS, max(0, $responsetimems)),
                'timecreated' => $now,
            ]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        }

        card_reviewed::create([
            'context' => context_course::instance((int)$card->courseid),
            'objectid' => $cardid,
            'relateduserid' => $userid,
            'other' => ['rating' => $rating],
        ])->trigger();

        return $result;
    }

    /**
     * Count a new miss of a quiz question as a lapse of its card.
     *
     * Only cards the learner has already studied change. Nothing is logged, because the learner did not rate the card.
     *
     * @param int $cardid Card built from the question.
     * @param int $userid Learner.
     * @param int $now Time of the miss.
     * @param stdClass $config Resolved course deck settings.
     * @return bool Whether a memory state was changed.
     */
    public static function apply_lapse(int $cardid, int $userid, int $now, stdClass $config): bool {
        global $DB;
        $previous = $DB->get_record('block_spacedeck_state', ['userid' => $userid, 'cardid' => $cardid]);
        if (!$previous || $previous->state === fsrs_engine::STATE_NEW) {
            return false;
        }
        $engine = new fsrs_engine((float)$config->targetretention);
        $result = $engine->review($previous, fsrs_engine::RATING_AGAIN, $now, (int)$config->examdate);
        self::save_state($previous, $result, $userid, $cardid, $now);
        return true;
    }

    /**
     * Insert or update a memory state.
     *
     * @param stdClass|null $previous Stored state, or null when the learner never studied the card.
     * @param stdClass $result New state from the engine.
     * @param int $userid Learner.
     * @param int $cardid Card.
     * @param int $now Current time.
     * @return int State id.
     */
    private static function save_state(?stdClass $previous, stdClass $result, int $userid, int $cardid, int $now): int {
        global $DB;
        $record = (object)[
            'userid' => $userid,
            'cardid' => $cardid,
            'difficulty' => round($result->difficulty, 5),
            'stability' => round($result->stability, 5),
            'retrievability' => round($result->retrievability, 5),
            'reps' => $result->reps,
            'lapses' => $result->lapses,
            'state' => $result->state,
            'lastreview' => $result->lastreview,
            'nextdue' => $result->nextdue,
            'timemodified' => $now,
        ];
        if ($previous) {
            $record->id = (int)$previous->id;
            $DB->update_record('block_spacedeck_state', $record);
            return $record->id;
        }
        $record->timecreated = $now;
        return (int)$DB->insert_record('block_spacedeck_state', $record);
    }
}
