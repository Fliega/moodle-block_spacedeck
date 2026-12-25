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

use block_spacedeck\event\card_flagged;
use block_spacedeck\local\card_access;
use block_spacedeck\local\deck;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use core_text;
use invalid_parameter_exception;

/**
 * Web service letting a learner report a problem with a card to the teacher.
 *
 * A learner has at most one open report a card: reporting again updates it.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class flag_card extends external_api {
    /** @var int Longest note, in characters. */
    public const MAX_DETAILS = 1000;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT, 'Card reported'),
            'reason' => new external_value(PARAM_ALPHA, 'Kind of problem: ' . implode(', ', deck::FLAG_REASONS)),
            'details' => new external_value(
                PARAM_RAW,
                'Optional note for the teacher as plain text, up to ' . self::MAX_DETAILS . ' characters',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Report a problem with a card.
     *
     * @param int $cardid Card.
     * @param string $reason Kind of problem.
     * @param string $details Note for the teacher.
     * @return array
     * @throws invalid_parameter_exception When the reason is unknown.
     */
    public static function execute(int $cardid, string $reason, string $details = ''): array {
        global $DB, $USER;
        [
            'cardid' => $cardid,
            'reason' => $reason,
            'details' => $details,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cardid' => $cardid,
            'reason' => $reason,
            'details' => $details,
        ]);
        if (!in_array($reason, deck::FLAG_REASONS, true)) {
            throw new invalid_parameter_exception('Unknown reason.');
        }
        $userid = (int)$USER->id;

        [$card, $context] = card_access::load($cardid);
        self::validate_context($context);
        $config = card_access::require_deck($context);
        card_access::require_allowed(card_access::is_visible($card, $userid, $config));

        $details = core_text::substr(trim($details), 0, self::MAX_DETAILS);
        $now = time();
        $open = $DB->get_record('block_spacedeck_flags', ['cardid' => $cardid, 'userid' => $userid, 'resolved' => 0]);
        if ($open) {
            $DB->update_record('block_spacedeck_flags', (object)[
                'id' => (int)$open->id,
                'reason' => $reason,
                'details' => $details,
                'timemodified' => $now,
            ]);
            $flagid = (int)$open->id;
        } else {
            $flagid = (int)$DB->insert_record('block_spacedeck_flags', (object)[
                'cardid' => $cardid,
                'userid' => $userid,
                'reason' => $reason,
                'details' => $details,
                'resolved' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }

        card_flagged::create([
            'context' => $context,
            'objectid' => $cardid,
            'other' => ['reason' => $reason],
        ])->trigger();

        return ['flagid' => $flagid, 'updated' => (bool)$open];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'flagid' => new external_value(PARAM_INT, 'Report id'),
            'updated' => new external_value(PARAM_BOOL, 'Whether an open report by the same learner was updated'),
        ]);
    }
}
