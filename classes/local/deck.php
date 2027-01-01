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

namespace block_spacedeck\local;

use block_spacedeck\scheduler\fsrs_engine;
use cache;
use context;
use context_course;
use stdClass;

/**
 * Deck modes, card sources and instance configuration helpers.
 *
 * Holds the constants shared by the block, the edit form and the backend, merges block instance
 * configuration with site defaults, and answers the light queries the sidebar needs.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deck {
    /** @var string Teacher cards plus cards from the learner's quiz mistakes. */
    public const MODE_HYBRID = 'hybrid';

    /** @var string Only cards from the learner's quiz mistakes. */
    public const MODE_AUTO = 'auto';

    /** @var string Only teacher cards. */
    public const MODE_CURATED = 'curated';

    /** @var string Teacher cards plus approved learner cards. */
    public const MODE_COLLABORATIVE = 'collaborative';

    /** @var string Card written by a teacher. */
    public const SOURCE_CURATED = 'curated';

    /** @var string Personal card built from a missed quiz question. */
    public const SOURCE_QUIZ = 'quiz_auto';

    /** @var string Card submitted by a learner. */
    public const SOURCE_STUDENT = 'student';

    /** @var string Card is in the study queue. */
    public const STATUS_ACTIVE = 'active';

    /** @var string Card waits for approval or for the quiz review to open. */
    public const STATUS_PENDING = 'pending';

    /** @var string Card is hidden from learners. */
    public const STATUS_HIDDEN = 'hidden';

    /** @var string[] Kinds of problem a learner can report on a card. */
    public const FLAG_REASONS = ['unclear', 'wrong', 'other'];

    /** @var float Lowest target retention a teacher can pick. */
    public const RETENTION_MIN = 0.80;

    /** @var float Highest target retention a teacher can pick. */
    public const RETENTION_MAX = 0.95;

    /** @var int Largest number of new cards a day that can be configured. */
    public const NEW_PER_DAY_MAX = 100;

    /** @var int Most tags offered in the tag filter of the focus session. */
    public const MAX_FILTER_TAGS = 100;

    /**
     * Deck modes with their display names.
     *
     * @return array<string, string>
     */
    public static function modes(): array {
        $modes = [];
        foreach ([self::MODE_HYBRID, self::MODE_AUTO, self::MODE_CURATED, self::MODE_COLLABORATIVE] as $mode) {
            $modes[$mode] = get_string('mode_' . $mode, 'block_spacedeck');
        }
        return $modes;
    }

    /**
     * Card sources that feed a deck mode.
     *
     * @param string $mode One of the MODE_* constants.
     * @return string[]
     */
    public static function sources_for_mode(string $mode): array {
        return match ($mode) {
            self::MODE_AUTO => [self::SOURCE_QUIZ],
            self::MODE_CURATED => [self::SOURCE_CURATED],
            self::MODE_COLLABORATIVE => [self::SOURCE_CURATED, self::SOURCE_STUDENT],
            default => [self::SOURCE_CURATED, self::SOURCE_QUIZ],
        };
    }

    /**
     * Target retention choices, from 80% to 95% in steps of 5.
     *
     * @return array<string, string> Value as a decimal string, label as a percentage.
     */
    public static function retention_options(): array {
        $options = [];
        for ($percent = 80; $percent <= 95; $percent += 5) {
            $options[sprintf('%.2f', $percent / 100)] = get_string('percents', 'moodle', $percent);
        }
        return $options;
    }

    /**
     * Mastery threshold choices, from 50% to 100% in steps of 5.
     *
     * @return array<string, string> Value as a decimal string, label as a percentage.
     */
    public static function threshold_options(): array {
        $options = [];
        for ($percent = 50; $percent <= 100; $percent += 5) {
            $options[sprintf('%.2f', $percent / 100)] = get_string('percents', 'moodle', $percent);
        }
        return $options;
    }

    /**
     * Site defaults for a new block instance, taken from the plugin settings.
     *
     * @return stdClass
     */
    public static function site_defaults(): stdClass {
        $config = get_config('block_spacedeck');
        $defaults = new stdClass();
        $defaults->deckmode = self::clean_mode((string)($config->defaultdeckmode ?? self::MODE_HYBRID));
        $defaults->targetretention = self::clean_retention((float)($config->defaulttargetretention ?? 0.90));
        $defaults->masterythreshold = self::clean_threshold((float)($config->defaultmasterythreshold ?? 0.80));
        $defaults->newperday = self::clean_newperday((int)($config->defaultnewperday ?? 10));
        $defaults->examdate = 0;
        $defaults->freezenow = 0;
        $defaults->freezestart = 0;
        $defaults->freezeend = 0;
        $defaults->freezenowsince = 0;
        $defaults->pauseshiftedto = 0;
        return $defaults;
    }

    /**
     * Instance configuration merged over the site defaults, with every value cleaned.
     *
     * @param stdClass|null $config Block instance configuration, or null when none is saved yet.
     * @return stdClass
     */
    public static function resolve_config(?stdClass $config): stdClass {
        $resolved = self::site_defaults();
        if ($config === null) {
            return $resolved;
        }
        foreach (get_object_vars($resolved) as $key => $default) {
            if (isset($config->$key)) {
                $resolved->$key = $config->$key;
            }
        }
        $resolved->deckmode = self::clean_mode((string)$resolved->deckmode);
        $resolved->targetretention = self::clean_retention((float)$resolved->targetretention);
        $resolved->masterythreshold = self::clean_threshold((float)$resolved->masterythreshold);
        $resolved->newperday = self::clean_newperday((int)$resolved->newperday);
        $resolved->examdate = max(0, (int)$resolved->examdate);
        $resolved->freezenow = empty($resolved->freezenow) ? 0 : 1;
        $resolved->freezestart = max(0, (int)$resolved->freezestart);
        $resolved->freezeend = max(0, (int)$resolved->freezeend);
        $resolved->freezenowsince = $resolved->freezenow ? max(0, (int)$resolved->freezenowsince) : 0;
        $resolved->pauseshiftedto = max(0, (int)$resolved->pauseshiftedto);
        return $resolved;
    }

    /**
     * Whether studying is paused by the exam freeze switch or window.
     *
     * @param stdClass $config Resolved configuration from {@see resolve_config()}.
     * @param int $now Current time.
     * @return bool
     */
    public static function is_frozen(stdClass $config, int $now): bool {
        if (!empty($config->freezenow)) {
            return true;
        }
        if (empty($config->freezestart) || empty($config->freezeend)) {
            return false;
        }
        return $now >= (int)$config->freezestart && $now <= (int)$config->freezeend;
    }

    /**
     * Tags of a card as a list.
     *
     * @param string $tags Comma separated tags as stored.
     * @return string[]
     */
    public static function split_tags(string $tags): array {
        return array_values(array_filter(array_map('trim', explode(',', $tags)), fn(string $tag): bool => $tag !== ''));
    }

    /**
     * A tag or a name of a question as plain text, for places that escape it themselves.
     *
     * Names in several languages go through the filters. Others stay as they are, because format_string() would cut a text
     * such as "p<0.05" at the sign.
     *
     * @param string $name Text as stored.
     * @param context $context Context for the filters.
     * @return string
     */
    public static function plain_name(string $name, context $context): string {
        if (!preg_match('~<(span|lang)\b[^>]*\blang=|\{mlang~i', $name)) {
            return $name;
        }
        $text = format_string($name, true, ['context' => $context, 'escape' => false]);
        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Shorten plain text. Unlike shorten_text() it does not take the rest of the text after a "<" for a tag.
     *
     * @param string $text Plain text.
     * @param int $length Most characters.
     * @return string
     */
    public static function shorten(string $text, int $length): string {
        return \core_text::strlen($text) <= $length ? $text : rtrim(\core_text::substr($text, 0, $length - 3)) . '...';
    }

    /**
     * Tags of the cards a learner can study in a course, for the tag filter of the focus session.
     *
     * @param int $userid Learner.
     * @param int $courseid Course.
     * @param stdClass $config Resolved deck settings of the course.
     * @return string[] Tags in alphabetical order, each once whatever its case (the spelling that sorts first wins),
     *     at most MAX_FILTER_TAGS.
     */
    public static function study_tags(int $userid, int $courseid, stdClass $config): array {
        global $DB;
        [$sourcesql, $params] = self::sources_sql([$courseid => $config]);
        $lists = $DB->get_fieldset_sql(
            "SELECT DISTINCT c.tags
               FROM {block_spacedeck_cards} c
              WHERE c.status = :active
                AND $sourcesql
                AND (c.ownerid IS NULL OR c.ownerid = :owner)
                AND c.tags IS NOT NULL
                AND c.tags <> ''",
            $params + ['active' => self::STATUS_ACTIVE, 'owner' => $userid]
        );
        sort($lists, SORT_STRING);
        $tags = [];
        foreach ($lists as $list) {
            foreach (self::split_tags((string)$list) as $tag) {
                $tags[\core_text::strtolower($tag)] ??= $tag;
            }
        }
        ksort($tags, SORT_NATURAL);
        return array_slice(array_values($tags), 0, self::MAX_FILTER_TAGS);
    }

    /**
     * Votes that bring a learner's suggested card into the course deck without teacher approval.
     *
     * @return int Zero when only teachers approve suggestions.
     */
    public static function promote_votes(): int {
        return max(0, (int)get_config('block_spacedeck', 'promotevotes'));
    }

    /**
     * Bring a suggestion with enough votes into the deck, unless a teacher decided about it in the meantime.
     *
     * @param int $cardid Card.
     * @param int $now Current time.
     * @return bool Whether the card is in the deck now.
     */
    public static function promote_suggestion(int $cardid, int $now): bool {
        global $DB;
        // One statement, so a card that a teacher hides at the same moment stays hidden.
        $DB->execute(
            "UPDATE {block_spacedeck_cards}
                SET status = :active, timemodified = :now
              WHERE id = :id AND source = :source AND status = :pending",
            [
                'active' => self::STATUS_ACTIVE,
                'now' => $now,
                'id' => $cardid,
                'source' => self::SOURCE_STUDENT,
                'pending' => self::STATUS_PENDING,
            ]
        );
        return $DB->record_exists('block_spacedeck_cards', ['id' => $cardid, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * Number of cards due for a learner in each of the given courses.
     *
     * Only counts cards from the sources of each course's deck mode, so the numbers match the study queue. Courses
     * without a SpaceDeck block have no deck and are left out.
     *
     * @param int $userid Learner.
     * @param int[] $courseids Courses to include.
     * @param int $now Current time.
     * @return array<int, int> Due count keyed by course id. Courses with nothing due are left out.
     */
    public static function due_by_course(int $userid, array $courseids, int $now): array {
        global $DB;
        $configs = [];
        foreach ($courseids as $courseid) {
            $config = self::course_config((int)$courseid);
            if ($config !== null) {
                $configs[(int)$courseid] = $config;
            }
        }
        if (!$configs) {
            return [];
        }
        [$sourcesql, $params] = self::sources_sql($configs);
        $params += ['userid' => $userid, 'owner' => $userid, 'now' => $now, 'active' => self::STATUS_ACTIVE];
        $sql = "SELECT c.courseid, COUNT(1) AS due
                  FROM {block_spacedeck_state} s
                  JOIN {block_spacedeck_cards} c ON c.id = s.cardid
                 WHERE s.userid = :userid
                   AND s.nextdue <= :now
                   AND c.status = :active
                   AND $sourcesql
                   AND (c.ownerid IS NULL OR c.ownerid = :owner)
              GROUP BY c.courseid";
        $due = [];
        foreach ($DB->get_records_sql_menu($sql, $params) as $courseid => $count) {
            $due[(int)$courseid] = (int)$count;
        }
        return $due;
    }

    /**
     * SQL condition limiting cards to their course and the sources of that course's deck mode.
     *
     * @param stdClass[] $configs Resolved settings keyed by course id.
     * @param string $alias Alias of block_spacedeck_cards in the query.
     * @return array{0: string, 1: array} Condition and its named parameters. Matches nothing when $configs is empty.
     */
    public static function sources_sql(array $configs, string $alias = 'c'): array {
        global $DB;
        $bymode = [];
        foreach ($configs as $courseid => $config) {
            $bymode[$config->deckmode][] = (int)$courseid;
        }
        $parts = [];
        $params = [];
        foreach ($bymode as $mode => $courseids) {
            [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'srccourse');
            [$sourcesql, $sourceparams] = $DB->get_in_or_equal(self::sources_for_mode($mode), SQL_PARAMS_NAMED, 'srcname');
            $parts[] = "($alias.courseid $coursesql AND $alias.source $sourcesql)";
            $params += $courseparams + $sourceparams;
        }
        if (!$parts) {
            return ['1 = 0', []];
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * How many more cards a learner may meet for the first time today in a course.
     *
     * A card counts as met when its first rating is logged, so the limit holds across devices and page loads. The day
     * starts at midnight in the learner's time zone.
     *
     * @param int $userid Learner.
     * @param int $courseid Course.
     * @param stdClass $config Resolved settings of the course deck.
     * @param int $now Current time.
     * @return int
     */
    public static function new_remaining_today(int $userid, int $courseid, stdClass $config, int $now): int {
        global $DB;
        $met = $DB->count_records_select(
            'block_spacedeck_logs',
            'userid = :userid AND courseid = :courseid AND state = :new AND timecreated >= :since',
            ['userid' => $userid, 'courseid' => $courseid, 'new' => fsrs_engine::STATE_NEW, 'since' => usergetmidnight($now)]
        );
        return max(0, (int)$config->newperday - $met);
    }

    /**
     * Number of cards in a course waiting for teacher approval.
     *
     * @param int $courseid Course.
     * @return int
     */
    public static function count_awaiting_approval(int $courseid): int {
        global $DB;
        return $DB->count_records('block_spacedeck_cards', [
            'courseid' => $courseid,
            'source' => self::SOURCE_STUDENT,
            'status' => self::STATUS_PENDING,
        ]);
    }

    /**
     * Number of suggestions of others in a course that a learner has not voted for yet.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return int
     */
    public static function count_awaiting_vote(int $courseid, int $userid): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(c.id)
               FROM {block_spacedeck_cards} c
          LEFT JOIN {block_spacedeck_votes} v ON v.cardid = c.id AND v.userid = :userid
              WHERE c.courseid = :courseid AND c.source = :source AND c.status = :pending
                AND v.id IS NULL AND c.creatorid <> :authorid",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'source' => self::SOURCE_STUDENT,
                'pending' => self::STATUS_PENDING,
                'authorid' => $userid,
            ]
        );
    }

    /**
     * Number of active cards in a course the learner has never studied, for the given mode.
     *
     * @param int $userid Learner.
     * @param int $courseid Course.
     * @param string $mode Deck mode.
     * @return int
     */
    public static function count_unseen(int $userid, int $courseid, string $mode): int {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::sources_for_mode($mode), SQL_PARAMS_NAMED, 'src');
        $params += ['userid' => $userid, 'owner' => $userid, 'courseid' => $courseid, 'active' => self::STATUS_ACTIVE];
        $sql = "SELECT COUNT(1)
                  FROM {block_spacedeck_cards} c
             LEFT JOIN {block_spacedeck_state} s ON s.cardid = c.id AND s.userid = :userid
                 WHERE c.courseid = :courseid
                   AND c.status = :active
                   AND c.source $insql
                   AND (c.ownerid IS NULL OR c.ownerid = :owner)
                   AND s.id IS NULL";
        return (int)$DB->count_records_sql($sql, $params);
    }

    /**
     * Resolved configuration of the SpaceDeck block in a course, or null when the course has no SpaceDeck block.
     *
     * The returned object also carries blockinstanceid. Answers come from the courseconfig cache, which
     * {@see purge_course_config()} clears whenever a block is added, saved or removed.
     *
     * @param int $courseid Course.
     * @return stdClass|null
     */
    public static function course_config(int $courseid): ?stdClass {
        global $DB;
        $cache = cache::make('block_spacedeck', 'courseconfig');
        $cached = $cache->get($courseid);
        if ($cached === false) {
            $context = context_course::instance($courseid, IGNORE_MISSING);
            $instance = $context ? $DB->get_record(
                'block_instances',
                ['blockname' => 'spacedeck', 'parentcontextid' => $context->id],
                'id, configdata',
                IGNORE_MULTIPLE
            ) : false;
            $cached = (object)[
                'instanceid' => $instance ? (int)$instance->id : 0,
                'config' => $instance ? self::unpack_config((string)$instance->configdata) : null,
            ];
            $cache->set($courseid, $cached);
        }
        if (empty($cached->instanceid)) {
            return null;
        }
        $resolved = self::resolve_config($cached->config);
        $resolved->blockinstanceid = (int)$cached->instanceid;
        return $resolved;
    }

    /**
     * Forget the cached block configuration of a course.
     *
     * @param int $courseid Course.
     * @return void
     */
    public static function purge_course_config(int $courseid): void {
        cache::make('block_spacedeck', 'courseconfig')->delete($courseid);
    }

    /**
     * Block instance configuration from its stored form.
     *
     * @param string $configdata Base64 encoded, serialised configuration as kept in block_instances.
     * @return stdClass|null
     */
    public static function unpack_config(string $configdata): ?stdClass {
        if ($configdata === '') {
            return null;
        }
        $config = unserialize_object(base64_decode($configdata));
        return $config instanceof stdClass ? $config : null;
    }

    /**
     * Save a block instance configuration from code that has no block object, such as a scheduled task.
     *
     * @param int $instanceid Block instance.
     * @param int $courseid Course of the block.
     * @param stdClass $config Raw configuration to store.
     * @return void
     */
    public static function save_instance_config(int $instanceid, int $courseid, stdClass $config): void {
        global $DB;
        $DB->update_record('block_instances', (object)[
            'id' => $instanceid,
            'configdata' => base64_encode(serialize($config)),
            'timemodified' => time(),
        ]);
        self::purge_course_config($courseid);
    }

    /**
     * Push learners' schedules past the pauses that have ended, so that nothing counts as missed.
     *
     * Looks at the pause switch being turned off (between the previous and next settings) and at pause windows of
     * either settings that have ended. Each pause is applied once, in order, from where the last applied pause
     * ended. Also records when the pause switch was turned on. Sets freezenowsince and pauseshiftedto on $next.
     *
     * @param int $courseid Course.
     * @param stdClass $previous Resolved settings before the change.
     * @param stdClass $next Resolved settings after the change. The same object as $previous when nothing changed.
     * @param int $now Current time.
     * @return bool Whether $next was changed and needs saving.
     */
    public static function settle_pauses(int $courseid, stdClass $previous, stdClass $next, int $now): bool {
        $before = [(int)$next->freezenowsince, (int)$next->pauseshiftedto];
        $pauses = [];
        if ($previous->freezenow && !$next->freezenow && $previous->freezenowsince) {
            $pauses[] = [(int)$previous->freezenowsince, $now];
        }
        foreach ([$previous, $next] as $config) {
            if ($config->freezestart && $config->freezeend && $config->freezeend <= $now) {
                $pauses[] = [(int)$config->freezestart, (int)$config->freezeend];
            }
        }
        usort($pauses, fn(array $a, array $b): int => $a[1] <=> $b[1]);

        $shiftedto = (int)$previous->pauseshiftedto;
        foreach ($pauses as [$start, $end]) {
            $start = max($start, $shiftedto);
            if ($end > $start) {
                self::shift_for_pause($courseid, $start, $end);
                $shiftedto = $end;
            }
        }
        $next->pauseshiftedto = $shiftedto;
        if (!$next->freezenow) {
            $next->freezenowsince = 0;
        } else if (!$previous->freezenow || !$previous->freezenowsince) {
            $next->freezenowsince = $now;
        } else {
            $next->freezenowsince = (int)$previous->freezenowsince;
        }
        return $before !== [(int)$next->freezenowsince, (int)$next->pauseshiftedto];
    }

    /**
     * Move the last review and next review of every card studied before a pause by the length of the pause.
     *
     * Moving both keeps the time between them, so recall estimates ignore the days the deck was paused.
     *
     * @param int $courseid Course.
     * @param int $start Pause start.
     * @param int $end Pause end.
     * @return void
     */
    public static function shift_for_pause(int $courseid, int $start, int $end): void {
        global $DB;
        $length = $end - $start;
        if ($length <= 0) {
            return;
        }
        $sql = "UPDATE {block_spacedeck_state}
                   SET lastreview = lastreview + :shiftreview,
                       nextdue = nextdue + :shiftdue
                 WHERE lastreview > 0
                   AND lastreview < :pausestart
                   AND cardid IN (SELECT id FROM {block_spacedeck_cards} WHERE courseid = :courseid)";
        $DB->execute($sql, [
            'shiftreview' => $length,
            'shiftdue' => $length,
            'pausestart' => $start,
            'courseid' => $courseid,
        ]);
    }

    /**
     * Delete every card of a course together with learner states, logs, votes and flags.
     *
     * @param int $courseid Course.
     * @return void
     */
    public static function delete_course_cards(int $courseid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        self::delete_cards_where('courseid = :courseid', ['courseid' => $courseid]);
        $DB->delete_records('block_spacedeck_logs', ['courseid' => $courseid]);
        $transaction->allow_commit();
        self::purge_course_config($courseid);
    }

    /**
     * Delete the cards matching a condition, with their files and every state, log, vote and flag attached to them.
     *
     * @param string $where Condition on block_spacedeck_cards, without table alias.
     * @param array $params Named parameters of the condition.
     * @return void
     */
    public static function delete_cards_where(string $where, array $params): void {
        global $DB;
        card_files::delete_where($where, $params);
        $select = "cardid IN (SELECT id FROM {block_spacedeck_cards} WHERE $where)";
        foreach (['block_spacedeck_state', 'block_spacedeck_logs', 'block_spacedeck_votes', 'block_spacedeck_flags'] as $table) {
            $DB->delete_records_select($table, $select, $params);
        }
        $DB->delete_records_select('block_spacedeck_cards', $where, $params);
    }

    /**
     * Delete what one learner stored, in one course or everywhere.
     *
     * Removes the learner's memory states, review logs, votes and flags, the personal cards built from their quiz
     * mistakes and the cards they suggested. Cards they wrote as a teacher stay in the course without an author.
     *
     * @param int $userid Learner.
     * @param int|null $courseid Course, or null for every course.
     * @return void
     */
    public static function delete_user_data(int $userid, ?int $courseid = null): void {
        global $DB;
        $incourse = $courseid === null ? '' : ' AND courseid = :courseid';
        $cardincourse = $courseid === null ? '' :
            ' AND cardid IN (SELECT id FROM {block_spacedeck_cards} WHERE courseid = :courseid)';
        $params = ['userid' => $userid, 'courseid' => (int)$courseid];

        $transaction = $DB->start_delegated_transaction();
        $votedcards = $DB->get_fieldset_select('block_spacedeck_votes', 'cardid', 'userid = :userid' . $cardincourse, $params);
        foreach (['block_spacedeck_state', 'block_spacedeck_votes', 'block_spacedeck_flags'] as $table) {
            $DB->delete_records_select($table, 'userid = :userid' . $cardincourse, $params);
        }
        $DB->delete_records_select('block_spacedeck_logs', 'userid = :userid' . $incourse, $params);

        $own = '(ownerid = :owner OR (source = :student AND creatorid = :creator))' . $incourse;
        self::delete_cards_where($own, $params + ['owner' => $userid, 'student' => self::SOURCE_STUDENT, 'creator' => $userid]);
        $DB->set_field_select('block_spacedeck_cards', 'creatorid', 0, 'creatorid = :userid' . $incourse, $params);

        foreach (array_unique(array_map('intval', $votedcards)) as $cardid) {
            $DB->set_field(
                'block_spacedeck_cards',
                'votes',
                $DB->count_records('block_spacedeck_votes', ['cardid' => $cardid]),
                ['id' => $cardid]
            );
        }
        $transaction->allow_commit();
    }

    /**
     * Keep a deck mode inside the known modes.
     *
     * @param string $mode Raw value.
     * @return string
     */
    private static function clean_mode(string $mode): string {
        $known = [self::MODE_HYBRID, self::MODE_AUTO, self::MODE_CURATED, self::MODE_COLLABORATIVE];
        return in_array($mode, $known, true) ? $mode : self::MODE_HYBRID;
    }

    /**
     * Keep a target retention between 0.80 and 0.95.
     *
     * @param float $retention Raw value.
     * @return float
     */
    private static function clean_retention(float $retention): float {
        return round(min(self::RETENTION_MAX, max(self::RETENTION_MIN, $retention)), 2);
    }

    /**
     * Keep a mastery threshold between 0.05 and 1.
     *
     * @param float $threshold Raw value.
     * @return float
     */
    private static function clean_threshold(float $threshold): float {
        return round(min(1.0, max(0.05, $threshold)), 2);
    }

    /**
     * Keep the new cards a day between 0 and the maximum.
     *
     * @param int $newperday Raw value.
     * @return int
     */
    private static function clean_newperday(int $newperday): int {
        return min(self::NEW_PER_DAY_MAX, max(0, $newperday));
    }
}
