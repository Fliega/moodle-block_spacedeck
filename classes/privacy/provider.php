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

namespace block_spacedeck\privacy;

use block_spacedeck\local\card_files;
use block_spacedeck\local\deck;
use context;
use context_course;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use stdClass;

/**
 * Privacy provider: describes, exports and erases learners' cards, memory states, review logs, votes and flags.
 *
 * All data lives in the course context of the course the cards belong to.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data the plugin stores.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'block_spacedeck_cards' => ['courseid', 'source', 'ownerid', 'creatorid', 'fronthtml', 'backhtml', 'tags', 'status',
                'timecreated'],
            'block_spacedeck_state' => ['userid', 'cardid', 'difficulty', 'stability', 'retrievability', 'reps', 'lapses',
                'state', 'lastreview', 'nextdue'],
            'block_spacedeck_logs' => ['userid', 'cardid', 'courseid', 'rating', 'responsetimems', 'timecreated'],
            'block_spacedeck_votes' => ['userid', 'cardid', 'timecreated'],
            'block_spacedeck_flags' => ['userid', 'cardid', 'reason', 'details', 'resolved', 'timecreated'],
        ];
        foreach ($tables as $table => $fields) {
            $described = [];
            foreach ($fields as $field) {
                $described[$field] = "privacy:metadata:{$table}:{$field}";
            }
            $collection->add_database_table($table, $described, "privacy:metadata:{$table}");
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        return $collection;
    }

    /**
     * Course contexts where the user has deck data.
     *
     * @param int $userid User.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::course_queries() as $sql) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN ($sql) d ON d.courseid = ctx.instanceid
                  WHERE ctx.contextlevel = :courselevel",
                ['userid' => $userid, 'userid2' => $userid, 'courselevel' => CONTEXT_COURSE]
            );
        }
        return $contextlist;
    }

    /**
     * Users with deck data in a course context.
     *
     * @param userlist $userlist List to fill.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_course) {
            return;
        }
        $params = ['courseid' => (int)$context->instanceid];
        $userlist->add_from_sql('ownerid', 'SELECT ownerid FROM {block_spacedeck_cards}
                                             WHERE courseid = :courseid AND ownerid IS NOT NULL', $params);
        $userlist->add_from_sql('creatorid', 'SELECT creatorid FROM {block_spacedeck_cards}
                                               WHERE courseid = :courseid AND creatorid > 0', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {block_spacedeck_logs} WHERE courseid = :courseid', $params);
        foreach (['block_spacedeck_state', 'block_spacedeck_votes', 'block_spacedeck_flags'] as $table) {
            $userlist->add_from_sql('userid', "SELECT t.userid
                                                 FROM {{$table}} t
                                                 JOIN {block_spacedeck_cards} c ON c.id = t.cardid
                                                WHERE c.courseid = :courseid", $params);
        }
    }

    /**
     * Export the user's deck data in each approved course.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_course) {
                continue;
            }
            $data = self::user_data_in_course($userid, (int)$context->instanceid);
            if ($data) {
                writer::with_context($context)->export_data([get_string('pluginname', 'block_spacedeck')], (object)$data);
            }
        }
    }

    /**
     * Delete the deck data of every user in a course, keeping the cards teachers wrote.
     *
     * @param context $context Context to clear.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if (!$context instanceof context_course) {
            return;
        }
        $courseid = (int)$context->instanceid;
        $transaction = $DB->start_delegated_transaction();
        deck::delete_cards_where('courseid = :courseid AND source <> :curated', [
            'courseid' => $courseid,
            'curated' => deck::SOURCE_CURATED,
        ]);
        $incourse = 'cardid IN (SELECT id FROM {block_spacedeck_cards} WHERE courseid = :courseid)';
        foreach (['block_spacedeck_state', 'block_spacedeck_votes', 'block_spacedeck_flags'] as $table) {
            $DB->delete_records_select($table, $incourse, ['courseid' => $courseid]);
        }
        $DB->delete_records('block_spacedeck_logs', ['courseid' => $courseid]);
        $DB->set_field('block_spacedeck_cards', 'creatorid', 0, ['courseid' => $courseid]);
        $DB->set_field('block_spacedeck_cards', 'votes', 0, ['courseid' => $courseid]);
        $transaction->allow_commit();
    }

    /**
     * Delete the user's deck data in each approved course.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_course) {
                deck::delete_user_data($userid, (int)$context->instanceid);
            }
        }
    }

    /**
     * Delete the deck data of the approved users in one course.
     *
     * @param approved_userlist $userlist Approved users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_course) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            deck::delete_user_data((int)$userid, (int)$context->instanceid);
        }
    }

    /**
     * Queries returning the ids of courses where a user (:userid, and :userid2 where used twice) has deck data.
     *
     * @return string[]
     */
    private static function course_queries(): array {
        return [
            'SELECT courseid FROM {block_spacedeck_cards} WHERE ownerid = :userid OR creatorid = :userid2',
            'SELECT courseid FROM {block_spacedeck_logs} WHERE userid = :userid',
            'SELECT c.courseid FROM {block_spacedeck_state} t JOIN {block_spacedeck_cards} c ON c.id = t.cardid
              WHERE t.userid = :userid',
            'SELECT c.courseid FROM {block_spacedeck_votes} t JOIN {block_spacedeck_cards} c ON c.id = t.cardid
              WHERE t.userid = :userid',
            'SELECT c.courseid FROM {block_spacedeck_flags} t JOIN {block_spacedeck_cards} c ON c.id = t.cardid
              WHERE t.userid = :userid',
        ];
    }

    /**
     * Everything one user stored in one course deck, ready for export.
     *
     * @param int $userid User.
     * @param int $courseid Course.
     * @return array Sections with data; empty when there is nothing.
     */
    private static function user_data_in_course(int $userid, int $courseid): array {
        global $DB;
        $data = [];

        $cards = $DB->get_records_select(
            'block_spacedeck_cards',
            'courseid = :courseid AND (ownerid = :owner OR creatorid = :creator)',
            ['courseid' => $courseid, 'owner' => $userid, 'creator' => $userid],
            'id'
        );
        $context = context_course::instance($courseid);
        $writer = writer::with_context($context);
        $subcontext = [get_string('pluginname', 'block_spacedeck')];
        foreach ($cards as $card) {
            $sides = [];
            foreach (['fronthtml' => card_files::AREA_FRONT, 'backhtml' => card_files::AREA_BACK] as $field => $area) {
                $writer->export_area_files($subcontext, 'block_spacedeck', $area, (int)$card->id);
                $sides[$area] = $writer->rewrite_pluginfile_urls(
                    $subcontext,
                    'block_spacedeck',
                    $area,
                    (int)$card->id,
                    (string)$card->$field
                );
            }
            $data['cards'][] = [
                'source' => $card->source,
                'status' => $card->status,
                'front' => $sides[card_files::AREA_FRONT],
                'back' => $sides[card_files::AREA_BACK],
                'tags' => (string)$card->tags,
                'personal' => transform::yesno((int)$card->ownerid === $userid),
                'timecreated' => transform::datetime((int)$card->timecreated),
            ];
        }

        $states = self::user_rows_for_cards('block_spacedeck_state', $userid, $courseid, 't.id');
        foreach ($states as $state) {
            $data['memory'][] = [
                'card' => self::card_label($state),
                'difficulty' => (float)$state->difficulty,
                'stability' => (float)$state->stability,
                'reps' => (int)$state->reps,
                'lapses' => (int)$state->lapses,
                'state' => $state->state,
                'lastreview' => $state->lastreview ? transform::datetime((int)$state->lastreview) : '-',
                'nextdue' => $state->nextdue ? transform::datetime((int)$state->nextdue) : '-',
            ];
        }

        $logs = self::user_rows_for_cards('block_spacedeck_logs', $userid, $courseid, 't.timecreated, t.id');
        foreach ($logs as $log) {
            $data['reviews'][] = [
                'card' => self::card_label($log),
                'rating' => (int)$log->rating,
                'responsetimems' => (int)$log->responsetimems,
                'timecreated' => transform::datetime((int)$log->timecreated),
            ];
        }

        foreach (self::user_rows_for_cards('block_spacedeck_votes', $userid, $courseid, 't.id') as $vote) {
            $data['votes'][] = ['card' => self::card_label($vote), 'timecreated' => transform::datetime((int)$vote->timecreated)];
        }

        foreach (self::user_rows_for_cards('block_spacedeck_flags', $userid, $courseid, 't.id') as $flag) {
            $data['flags'][] = [
                'card' => self::card_label($flag),
                'reason' => $flag->reason,
                'details' => (string)$flag->details,
                'resolved' => transform::yesno(!empty($flag->resolved)),
                'timecreated' => transform::datetime((int)$flag->timecreated),
            ];
        }
        return $data;
    }

    /**
     * Rows of a per-user table for cards of one course, with the card front attached as cardfront.
     *
     * @param string $table block_spacedeck_state, _logs, _votes or _flags.
     * @param int $userid User.
     * @param int $courseid Course.
     * @param string $sort ORDER BY clause using alias t.
     * @return stdClass[]
     */
    private static function user_rows_for_cards(string $table, int $userid, int $courseid, string $sort): array {
        global $DB;
        $sql = "SELECT t.*, c.fronthtml AS cardfront
                  FROM {{$table}} t
                  JOIN {block_spacedeck_cards} c ON c.id = t.cardid
                 WHERE t.userid = :userid
                   AND c.courseid = :courseid
              ORDER BY $sort";
        return $DB->get_records_sql($sql, ['userid' => $userid, 'courseid' => $courseid]);
    }

    /**
     * Short plain text naming a card in the export.
     *
     * @param stdClass $row Row carrying cardfront.
     * @return string
     */
    private static function card_label(stdClass $row): string {
        return deck::shorten(trim(html_to_text((string)$row->cardfront, 0, false)), 100);
    }
}
