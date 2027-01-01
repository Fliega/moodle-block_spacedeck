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

use block_spacedeck\event\card_deleted;
use block_spacedeck\event\card_updated;
use context_course;
use core_user\fields;
use moodle_exception;
use stdClass;

/**
 * Teacher work on the shared cards of a course deck: listing, editing, approving, hiding, deleting and closing
 * learner reports.
 *
 * Personal cards built from a learner's quiz mistakes are never listed or changed here.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moderation {
    /** @var string Approve a waiting learner suggestion. */
    public const ACTION_APPROVE = 'approve';

    /** @var string Take a card out of the deck without deleting it. */
    public const ACTION_HIDE = 'hide';

    /** @var string Bring a hidden card back. */
    public const ACTION_SHOW = 'show';

    /** @var string Delete a card with every state, log, vote and report. */
    public const ACTION_DELETE = 'delete';

    /** @var string Close the open reports on a card. */
    public const ACTION_RESOLVE = 'resolve';

    /** @var string[] Status filters of the card list. */
    public const FILTERS = ['all', deck::STATUS_ACTIVE, deck::STATUS_PENDING, deck::STATUS_HIDDEN];

    /** @var int Most open reports listed. */
    public const FLAG_LIMIT = 100;

    /** @var int Course the moderator works in. */
    private int $courseid;

    /** @var int Teacher acting. */
    private int $userid;

    /**
     * Moderation of one course deck by one teacher.
     *
     * @param int $courseid Course.
     * @param int $userid Teacher acting.
     */
    public function __construct(int $courseid, int $userid) {
        $this->courseid = $courseid;
        $this->userid = $userid;
    }

    /**
     * Load a shared card of the course.
     *
     * @param int $cardid Card.
     * @return stdClass
     * @throws moodle_exception When the card is not a shared card of this course.
     */
    public function get_card(int $cardid): stdClass {
        global $DB;
        $card = $DB->get_record_select(
            'block_spacedeck_cards',
            'id = :id AND courseid = :courseid AND ownerid IS NULL',
            ['id' => $cardid, 'courseid' => $this->courseid]
        );
        if (!$card) {
            throw new moodle_exception('error_cardnotfound', 'block_spacedeck');
        }
        return $card;
    }

    /**
     * Apply one of the ACTION_* actions to a card.
     *
     * @param string $action Action.
     * @param int $cardid Card.
     * @return string Language string key of the confirmation to show.
     * @throws moodle_exception When the action is unknown or does not apply to the card.
     */
    public function apply(string $action, int $cardid): string {
        global $DB;
        if ($action === self::ACTION_DELETE && !$DB->record_exists('block_spacedeck_cards', ['id' => $cardid])) {
            // A second click, or another teacher was quicker. The card is gone, as asked for.
            return 'done_delete';
        }
        $card = $this->get_card($cardid);
        $wanted = [
            self::ACTION_APPROVE => deck::STATUS_ACTIVE,
            self::ACTION_SHOW => deck::STATUS_ACTIVE,
            self::ACTION_HIDE => deck::STATUS_HIDDEN,
        ];
        if (isset($wanted[$action]) && $card->status === $wanted[$action]) {
            // Done already, by a double click or by another teacher.
            return 'done_' . $action;
        }
        switch ($action) {
            case self::ACTION_APPROVE:
                $this->require_status($card, [deck::STATUS_PENDING]);
                $this->set_status($card, deck::STATUS_ACTIVE, 'approved');
                return 'done_approve';
            case self::ACTION_HIDE:
                $this->require_status($card, [deck::STATUS_ACTIVE, deck::STATUS_PENDING]);
                $this->set_status($card, deck::STATUS_HIDDEN, 'hidden');
                return 'done_hide';
            case self::ACTION_SHOW:
                $this->require_status($card, [deck::STATUS_HIDDEN]);
                $this->set_status($card, deck::STATUS_ACTIVE, 'shown');
                return 'done_show';
            case self::ACTION_RESOLVE:
                $this->resolve_flags($card);
                return 'done_resolve';
            case self::ACTION_DELETE:
                $this->delete($card);
                return 'done_delete';
        }
        throw new moodle_exception('error_unknownaction', 'block_spacedeck');
    }

    /**
     * Save new content for a card.
     *
     * @param stdClass $card Card record from {@see get_card()}.
     * @param stdClass $content Checked content: fronthtml, backhtml, tags and sectionid.
     * @return void
     */
    public function update_content(stdClass $card, stdClass $content): void {
        global $DB;
        $DB->update_record('block_spacedeck_cards', (object)[
            'id' => (int)$card->id,
            'fronthtml' => $content->fronthtml,
            'fronthtmlformat' => FORMAT_HTML,
            'backhtml' => $content->backhtml,
            'backhtmlformat' => FORMAT_HTML,
            'tags' => $content->tags,
            'sectionid' => $content->sectionid,
            'timemodified' => time(),
        ]);
        $this->trigger_updated((int)$card->id, 'edited');
    }

    /**
     * Shared cards of the course for the management list, newest first.
     *
     * @param string $filter One of FILTERS.
     * @param int $offset First record.
     * @param int $limit Most records.
     * @return array{0: stdClass[], 1: int} Cards, each with openflags, and the total number of matching cards.
     */
    public function list_cards(string $filter, int $offset, int $limit): array {
        global $DB;
        $where = 'c.courseid = :courseid AND c.ownerid IS NULL';
        $params = ['courseid' => $this->courseid];
        if ($filter !== 'all') {
            $where .= ' AND c.status = :status';
            $params['status'] = $filter;
        }
        $total = (int)$DB->count_records_sql("SELECT COUNT(1) FROM {block_spacedeck_cards} c WHERE $where", $params);
        $cards = $DB->get_records_sql(
            "SELECT c.*,
                    (SELECT COUNT(1) FROM {block_spacedeck_flags} f WHERE f.cardid = c.id AND f.resolved = :open) AS openflags
               FROM {block_spacedeck_cards} c
              WHERE $where
           ORDER BY c.timecreated DESC, c.id DESC",
            $params + ['open' => 0],
            $offset,
            $limit
        );
        return [array_values($cards), $total];
    }

    /**
     * Number of shared cards of the course in each status.
     *
     * @return array<string, int> Counts keyed by status, plus 'all'.
     */
    public function count_by_status(): array {
        global $DB;
        $counts = array_fill_keys(self::FILTERS, 0);
        $rows = $DB->get_records_sql_menu(
            "SELECT status, COUNT(1)
               FROM {block_spacedeck_cards}
              WHERE courseid = :courseid AND ownerid IS NULL
           GROUP BY status",
            ['courseid' => $this->courseid]
        );
        foreach ($rows as $status => $count) {
            if (isset($counts[$status])) {
                $counts[$status] = (int)$count;
            }
            $counts['all'] += (int)$count;
        }
        return $counts;
    }

    /**
     * Open learner reports on cards of the course, oldest first, with the reporter's name fields.
     *
     * @return stdClass[]
     */
    public function open_flags(): array {
        global $DB;
        $userfields = fields::for_name()->get_sql('u', false, '', '', false)->selects;
        return array_values($DB->get_records_sql(
            "SELECT f.id, f.cardid, f.userid AS reporterid, f.reason, f.details, f.timecreated, c.fronthtml,
                    c.fronthtmlformat, c.status, c.ownerid, $userfields
               FROM {block_spacedeck_flags} f
               JOIN {block_spacedeck_cards} c ON c.id = f.cardid
               JOIN {user} u ON u.id = f.userid
              WHERE c.courseid = :courseid AND f.resolved = :open
           ORDER BY f.timecreated ASC, f.id ASC",
            ['courseid' => $this->courseid, 'open' => 0],
            0,
            self::FLAG_LIMIT
        ));
    }

    /**
     * Number of open learner reports in the course.
     *
     * @return int
     */
    public function count_open_flags(): int {
        global $DB;
        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {block_spacedeck_flags} f
               JOIN {block_spacedeck_cards} c ON c.id = f.cardid
              WHERE c.courseid = :courseid AND f.resolved = :open",
            ['courseid' => $this->courseid, 'open' => 0]
        );
    }

    /**
     * Number of personal cards built from learners' quiz mistakes in the course.
     *
     * @return int
     */
    public function count_personal_cards(): int {
        global $DB;
        return $DB->count_records_select(
            'block_spacedeck_cards',
            'courseid = :courseid AND ownerid IS NOT NULL',
            ['courseid' => $this->courseid]
        );
    }

    /**
     * Refuse an action on a card in the wrong status.
     *
     * @param stdClass $card Card.
     * @param string[] $statuses Statuses the action applies to.
     * @return void
     * @throws moodle_exception When the card is in another status.
     */
    private function require_status(stdClass $card, array $statuses): void {
        if (!in_array($card->status, $statuses, true)) {
            throw new moodle_exception('error_wrongstatus', 'block_spacedeck');
        }
    }

    /**
     * Change the status of a card.
     *
     * @param stdClass $card Card.
     * @param string $status New status.
     * @param string $action Action named in the event.
     * @return void
     */
    private function set_status(stdClass $card, string $status, string $action): void {
        global $DB;
        $DB->update_record('block_spacedeck_cards', (object)[
            'id' => (int)$card->id,
            'status' => $status,
            'timemodified' => time(),
        ]);
        $this->trigger_updated((int)$card->id, $action);
    }

    /**
     * Close every open report on a card.
     *
     * @param stdClass $card Card.
     * @return void
     */
    private function resolve_flags(stdClass $card): void {
        global $DB;
        $open = $DB->get_records('block_spacedeck_flags', ['cardid' => (int)$card->id, 'resolved' => 0], '', 'id');
        if (!$open) {
            return;
        }
        $now = time();
        foreach (array_keys($open) as $flagid) {
            $DB->update_record('block_spacedeck_flags', (object)['id' => $flagid, 'resolved' => 1, 'timemodified' => $now]);
        }
        $this->trigger_updated((int)$card->id, 'resolved');
    }

    /**
     * Delete a card with everything attached to it.
     *
     * @param stdClass $card Card.
     * @return void
     */
    private function delete(stdClass $card): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        deck::delete_cards_where('id = :id', ['id' => (int)$card->id]);
        $transaction->allow_commit();
        card_deleted::create([
            'context' => context_course::instance($this->courseid),
            'objectid' => (int)$card->id,
            'userid' => $this->userid,
            'other' => ['source' => (string)$card->source],
        ])->trigger();
    }

    /**
     * Trigger the card_updated event.
     *
     * @param int $cardid Card.
     * @param string $action Action done.
     * @return void
     */
    private function trigger_updated(int $cardid, string $action): void {
        card_updated::create([
            'context' => context_course::instance($this->courseid),
            'objectid' => $cardid,
            'userid' => $this->userid,
            'other' => ['action' => $action],
        ])->trigger();
    }
}
