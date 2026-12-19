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

use context_course;
use moodle_exception;
use stdClass;

/**
 * Who may see, rate, flag and vote on a card.
 *
 * Every web service that acts on one card loads it here, so the same rules apply on the course page, the Dashboard
 * and in the mobile app.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_access {
    /**
     * Load a card and the context of its course.
     *
     * @param int $cardid Card.
     * @return array{0: stdClass, 1: context_course} Card record and course context.
     * @throws moodle_exception When the card does not exist.
     */
    public static function load(int $cardid): array {
        global $DB;
        $card = $DB->get_record('block_spacedeck_cards', ['id' => $cardid]);
        if (!$card) {
            throw new moodle_exception('error_cardnotfound', 'block_spacedeck');
        }
        return [$card, context_course::instance((int)$card->courseid)];
    }

    /**
     * Settings of a course deck a learner may study, after checking the site switch, the block and the capability.
     *
     * @param context_course $context Course context, already validated by the caller.
     * @return stdClass Resolved deck settings.
     * @throws moodle_exception When SpaceDeck is off, the course has no deck or the user may not study it.
     */
    public static function require_deck(context_course $context): stdClass {
        if (!get_config('block_spacedeck', 'enabled')) {
            throw new moodle_exception('error_disabled', 'block_spacedeck');
        }
        require_capability('block/spacedeck:study', $context);
        $config = deck::course_config((int)$context->instanceid);
        if ($config === null) {
            throw new moodle_exception('error_nodeck', 'block_spacedeck');
        }
        return $config;
    }

    /**
     * Whether a card belongs in a learner's study queue: active, from a source of the deck mode, shared or theirs.
     *
     * @param stdClass $card Card record.
     * @param int $userid Learner.
     * @param stdClass $config Resolved deck settings of the card's course.
     * @return bool
     */
    public static function is_studyable(stdClass $card, int $userid, stdClass $config): bool {
        return $card->status === deck::STATUS_ACTIVE
            && in_array($card->source, deck::sources_for_mode($config->deckmode), true)
            && self::is_shared_or_own($card, $userid);
    }

    /**
     * Whether a card is a learner suggestion that classmates can see and vote on.
     *
     * @param stdClass $card Card record.
     * @param stdClass $config Resolved deck settings of the card's course.
     * @return bool
     */
    public static function is_votable(stdClass $card, stdClass $config): bool {
        return $card->source === deck::SOURCE_STUDENT
            && in_array(deck::SOURCE_STUDENT, deck::sources_for_mode($config->deckmode), true)
            && in_array($card->status, [deck::STATUS_ACTIVE, deck::STATUS_PENDING], true);
    }

    /**
     * Whether a learner can see a card at all: in the queue, or as a suggestion to vote on.
     *
     * @param stdClass $card Card record.
     * @param int $userid Learner.
     * @param stdClass $config Resolved deck settings of the card's course.
     * @return bool
     */
    public static function is_visible(stdClass $card, int $userid, stdClass $config): bool {
        return self::is_studyable($card, $userid, $config) || self::is_votable($card, $config);
    }

    /**
     * Refuse a card the learner cannot see, with the same answer as for a card that does not exist.
     *
     * @param bool $allowed Result of one of the checks above.
     * @return void
     * @throws moodle_exception When not allowed.
     */
    public static function require_allowed(bool $allowed): void {
        if (!$allowed) {
            throw new moodle_exception('error_cardnotfound', 'block_spacedeck');
        }
    }

    /**
     * Whether a card is shared with the course or is the learner's own personal card.
     *
     * @param stdClass $card Card record.
     * @param int $userid Learner.
     * @return bool
     */
    private static function is_shared_or_own(stdClass $card, int $userid): bool {
        return $card->ownerid === null || (int)$card->ownerid === $userid;
    }
}
