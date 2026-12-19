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

use stdClass;

/**
 * Builds a learner's study queue: cards due first, oldest due first, then new cards up to the daily limit.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class queue {
    /** @var int Most cards returned in one call. */
    public const MAX_LIMIT = 100;

    /** @var string Memory state columns selected with each card, prefixed to keep them apart from card columns. */
    private const STATE_FIELDS = 's.id AS stateid, s.difficulty AS statedifficulty, s.stability AS statestability,
        s.retrievability AS stateretrievability, s.reps AS statereps, s.lapses AS statelapses, s.state AS statename,
        s.lastreview AS statelastreview, s.nextdue AS statenextdue';

    /**
     * Next cards for a learner across one or more course decks.
     *
     * @param int $userid Learner.
     * @param stdClass[] $configs Resolved settings of decks the learner may study, keyed by course id.
     * @param int $now Current time.
     * @param int $limit Most cards to return, 1 to {@see MAX_LIMIT}.
     * @param int $sectionid Only cards linked to this course section, or 0 for all.
     * @param string $tag Only cards with this tag, ignoring case, or '' for all.
     * @return stdClass With cards (card records, each with a state object or null), duecount and newcount: every
     *     card due and every new card still allowed today, whatever the limit.
     */
    public static function build(
        int $userid,
        array $configs,
        int $now,
        int $limit,
        int $sectionid = 0,
        string $tag = ''
    ): stdClass {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $result = (object)['cards' => [], 'duecount' => 0, 'newcount' => 0];
        if (!$configs) {
            return $result;
        }
        [$filtersql, $filterparams] = self::filter_sql($sectionid, $tag);
        $result->duecount = self::count_due($userid, $configs, $now, $filtersql, $filterparams);
        $result->cards = self::due_cards($userid, $configs, $now, $limit, $filtersql, $filterparams);

        foreach ($configs as $courseid => $config) {
            $allowed = deck::new_remaining_today($userid, (int)$courseid, $config, $now);
            if ($allowed === 0) {
                continue;
            }
            $unseen = self::new_cards($userid, (int)$courseid, $config, $allowed, $filtersql, $filterparams);
            $result->newcount += count($unseen);
            $room = $limit - count($result->cards);
            if ($room > 0) {
                $result->cards = array_merge($result->cards, array_slice($unseen, 0, $room));
            }
        }
        return $result;
    }

    /**
     * Number of cards due now.
     *
     * @param int $userid Learner.
     * @param stdClass[] $configs Deck settings keyed by course id.
     * @param int $now Current time.
     * @param string $filtersql Section and tag condition from {@see filter_sql()}.
     * @param array $filterparams Its parameters.
     * @return int
     */
    private static function count_due(int $userid, array $configs, int $now, string $filtersql, array $filterparams): int {
        global $DB;
        [$where, $params] = self::due_where($userid, $configs, $now, $filtersql, $filterparams);
        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {block_spacedeck_cards} c
               JOIN {block_spacedeck_state} s ON s.cardid = c.id AND s.userid = :userid
              WHERE $where",
            $params
        );
    }

    /**
     * Cards due now, the longest overdue first.
     *
     * @param int $userid Learner.
     * @param stdClass[] $configs Deck settings keyed by course id.
     * @param int $now Current time.
     * @param int $limit Most cards.
     * @param string $filtersql Section and tag condition from {@see filter_sql()}.
     * @param array $filterparams Its parameters.
     * @return stdClass[]
     */
    private static function due_cards(
        int $userid,
        array $configs,
        int $now,
        int $limit,
        string $filtersql,
        array $filterparams
    ): array {
        global $DB;
        [$where, $params] = self::due_where($userid, $configs, $now, $filtersql, $filterparams);
        $records = $DB->get_records_sql(
            "SELECT c.*, " . self::STATE_FIELDS . "
               FROM {block_spacedeck_cards} c
               JOIN {block_spacedeck_state} s ON s.cardid = c.id AND s.userid = :userid
              WHERE $where
           ORDER BY s.nextdue ASC, c.id ASC",
            $params,
            0,
            $limit
        );
        return array_map(fn(stdClass $row): stdClass => self::split_state($row), array_values($records));
    }

    /**
     * Cards the learner has never rated, in the order the teacher added them.
     *
     * @param int $userid Learner.
     * @param int $courseid Course.
     * @param stdClass $config Deck settings of the course.
     * @param int $limit Most cards.
     * @param string $filtersql Section and tag condition from {@see filter_sql()}.
     * @param array $filterparams Its parameters.
     * @return stdClass[]
     */
    private static function new_cards(
        int $userid,
        int $courseid,
        stdClass $config,
        int $limit,
        string $filtersql,
        array $filterparams
    ): array {
        global $DB;
        [$sourcesql, $params] = deck::sources_sql([$courseid => $config]);
        $params += ['userid' => $userid, 'owner' => $userid, 'active' => deck::STATUS_ACTIVE] + $filterparams;
        $records = $DB->get_records_sql(
            "SELECT c.*
               FROM {block_spacedeck_cards} c
          LEFT JOIN {block_spacedeck_state} s ON s.cardid = c.id AND s.userid = :userid
              WHERE s.id IS NULL
                AND c.status = :active
                AND $sourcesql
                AND (c.ownerid IS NULL OR c.ownerid = :owner)
                $filtersql
           ORDER BY c.timecreated ASC, c.id ASC",
            $params,
            0,
            $limit
        );
        return array_map(function (stdClass $card): stdClass {
            $card->memory = null;
            return $card;
        }, array_values($records));
    }

    /**
     * Condition shared by the due count and the due list.
     *
     * @param int $userid Learner.
     * @param stdClass[] $configs Deck settings keyed by course id.
     * @param int $now Current time.
     * @param string $filtersql Section and tag condition from {@see filter_sql()}.
     * @param array $filterparams Its parameters.
     * @return array{0: string, 1: array} Condition and named parameters.
     */
    private static function due_where(int $userid, array $configs, int $now, string $filtersql, array $filterparams): array {
        [$sourcesql, $params] = deck::sources_sql($configs);
        $params += ['userid' => $userid, 'owner' => $userid, 'now' => $now, 'active' => deck::STATUS_ACTIVE];
        $where = "s.nextdue <= :now
              AND c.status = :active
              AND $sourcesql
              AND (c.ownerid IS NULL OR c.ownerid = :owner)
              $filtersql";
        return [$where, $params + $filterparams];
    }

    /**
     * Condition on the card section and tag, starting with AND, or empty without filters.
     *
     * Tags are stored comma separated, so a tag matches when the list wrapped in commas contains it wrapped in commas.
     *
     * @param int $sectionid Section, or 0.
     * @param string $tag Tag, or ''.
     * @return array{0: string, 1: array} Condition and named parameters.
     */
    private static function filter_sql(int $sectionid, string $tag): array {
        global $DB;
        $sql = '';
        $params = [];
        if ($sectionid) {
            $sql .= ' AND c.sectionid = :sectionid';
            $params['sectionid'] = $sectionid;
        }
        $tag = trim($tag);
        if ($tag !== '') {
            $tags = $DB->sql_concat("','", 'c.tags', "','");
            $sql .= ' AND ' . $DB->sql_like($tags, ':tag', false, false);
            $params['tag'] = '%,' . $DB->sql_like_escape($tag) . ',%';
        }
        return [$sql, $params];
    }

    /**
     * Move the selected state columns of a row into a memory object, leaving a plain card record.
     *
     * @param stdClass $row Card columns plus the prefixed state columns.
     * @return stdClass Card record with a memory property.
     */
    private static function split_state(stdClass $row): stdClass {
        $row->memory = (object)[
            'id' => (int)$row->stateid,
            'difficulty' => (float)$row->statedifficulty,
            'stability' => (float)$row->statestability,
            'retrievability' => (float)$row->stateretrievability,
            'reps' => (int)$row->statereps,
            'lapses' => (int)$row->statelapses,
            'state' => (string)$row->statename,
            'lastreview' => (int)$row->statelastreview,
            'nextdue' => (int)$row->statenextdue,
        ];
        foreach (
            ['stateid', 'statedifficulty', 'statestability', 'stateretrievability', 'statereps', 'statelapses',
                'statename', 'statelastreview', 'statenextdue'] as $field
        ) {
            unset($row->$field);
        }
        return $row;
    }
}
