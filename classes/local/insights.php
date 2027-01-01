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

use block_spacedeck\scheduler\fsrs_engine;
use core_date;
use core_text;
use DateTimeImmutable;
use stdClass;

/**
 * Figures shown in the block and on the class memory report: exam readiness, study streak and the topics a class
 * forgets fastest.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class insights {
    /** @var int Longest streak counted, in days. Older logs are not read. */
    public const STREAK_MAX_DAYS = 366;

    /** @var int Most topics on the class memory report. */
    public const TOPIC_LIMIT = 30;

    /** @var int Fewest learners a topic needs before the report shows it, so nobody can be singled out. */
    public const MIN_LEARNERS = 3;

    /** @var float[] Upper stability bounds, in days, of heat levels 0 to 3. Anything above is level 4. */
    private const HEAT_BOUNDS = [1.0, 7.0, 21.0, 60.0];

    /**
     * Exam readiness of a learner in one course: the mean chance of recalling each card of the deck right now.
     *
     * Cards never studied count as zero, so the figure only reaches 100% once the whole deck is known.
     *
     * @param int $userid Learner.
     * @param int $courseid Course.
     * @param stdClass $config Resolved deck settings of the course.
     * @param int $now Current time.
     * @return array{cards: int, studied: int, readiness: float} Readiness from 0 to 1.
     */
    public static function readiness(int $userid, int $courseid, stdClass $config, int $now): array {
        global $DB;
        [$sourcesql, $params] = deck::sources_sql([$courseid => $config]);
        $params += ['owner' => $userid, 'active' => deck::STATUS_ACTIVE];
        $from = "FROM {block_spacedeck_cards} c
                 WHERE c.status = :active
                   AND $sourcesql
                   AND (c.ownerid IS NULL OR c.ownerid = :owner)";
        $cards = (int)$DB->count_records_sql("SELECT COUNT(1) $from", $params);
        $result = ['cards' => $cards, 'studied' => 0, 'readiness' => 0.0];
        if ($cards === 0) {
            return $result;
        }

        $engine = new fsrs_engine((float)$config->targetretention);
        $sum = 0.0;
        $rs = $DB->get_recordset_sql(
            "SELECT s.id, s.state, s.stability, s.lastreview
               FROM {block_spacedeck_state} s
               JOIN {block_spacedeck_cards} c ON c.id = s.cardid
              WHERE s.userid = :userid
                AND c.status = :active
                AND $sourcesql
                AND (c.ownerid IS NULL OR c.ownerid = :owner)",
            $params + ['userid' => $userid]
        );
        foreach ($rs as $state) {
            $result['studied']++;
            $sum += $engine->current_retrievability($state, $now);
        }
        $rs->close();
        $result['readiness'] = round(min(1.0, $sum / $cards), 4);
        return $result;
    }

    /**
     * Number of days in a row, up to today, on which the learner rated at least one card.
     *
     * A streak still counts when the learner has not studied yet today but did yesterday. Days start at midnight in
     * the learner's time zone.
     *
     * @param int $userid Learner.
     * @param int[] $courseids Courses to count, or an empty array for all courses.
     * @param int $now Current time.
     * @return array{days: int, today: bool} Streak length and whether today already counts.
     */
    public static function streak(int $userid, array $courseids, int $now): array {
        global $DB;
        $timezone = core_date::get_user_timezone_object();
        $params = [
            'userid' => $userid,
            'since' => $now - self::STREAK_MAX_DAYS * DAYSECS,
            'quarter' => 15 * MINSECS,
        ];
        $coursesql = '';
        if ($courseids) {
            [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
            $coursesql = "AND courseid $insql";
            $params += $inparams;
        }
        // Quarters of an hour keep the list short. Days start with one in every time zone, also when the clocks change.
        $quarters = $DB->get_fieldset_sql(
            "SELECT DISTINCT FLOOR(timecreated / :quarter) AS studyquarter
               FROM {block_spacedeck_logs}
              WHERE userid = :userid
                AND timecreated >= :since
                $coursesql",
            $params
        );
        $studied = [];
        foreach ($quarters as $quarter) {
            $time = new DateTimeImmutable('@' . (int)$quarter * 15 * MINSECS);
            $studied[$time->setTimezone($timezone)->format('Y-m-d')] = true;
        }
        $day = (new DateTimeImmutable('@' . $now))->setTimezone($timezone)->setTime(12, 0);
        $today = isset($studied[$day->format('Y-m-d')]);
        $day = $today ? $day : $day->modify('-1 day');
        $count = 0;
        while (isset($studied[$day->format('Y-m-d')])) {
            $count++;
            $day = $day->modify('-1 day');
        }
        return ['days' => $count, 'today' => $today];
    }

    /**
     * Days on the calendar of the current user until a time that lies ahead, at least 1.
     *
     * Counted from noon to noon: a day on which the clocks change has 23 or 25 hours.
     *
     * @param int $time Time ahead.
     * @param int $now Current time.
     * @return int
     */
    public static function days_until(int $time, int $now): int {
        $timezone = core_date::get_user_timezone_object();
        $noon = fn(int $at): int => (new DateTimeImmutable('@' . $at))->setTimezone($timezone)->setTime(12, 0)->getTimestamp();
        return max(1, (int)round(($noon($time) - $noon($now)) / DAYSECS));
    }

    /**
     * Topics of a course deck ranked by how fast the class forgets them: lowest mean stability first.
     *
     * A topic is a card tag; cards without tags are grouped by their course section. Personal quiz cards count
     * towards the topics of their tags or sections like shared cards. Topics studied by fewer than
     * {@see MIN_LEARNERS} learners are left out.
     *
     * @param int $courseid Course.
     * @param stdClass $config Resolved deck settings of the course.
     * @return stdClass[] Each with name, cards, learners, reviews, lapses, stability (days), lapserate and level 0 to 4.
     */
    public static function class_memory(int $courseid, stdClass $config): array {
        global $DB;
        [$sourcesql, $params] = deck::sources_sql([$courseid => $config]);
        $params += ['active' => deck::STATUS_ACTIVE];
        $rows = $DB->get_records_sql(
            "SELECT c.id, c.tags, c.sectionid,
                    COUNT(s.id) AS learners,
                    COALESCE(SUM(s.stability), 0) AS stabilitysum,
                    COALESCE(SUM(s.reps), 0) AS reps,
                    COALESCE(SUM(s.lapses), 0) AS lapses
               FROM {block_spacedeck_cards} c
               JOIN {block_spacedeck_state} s ON s.cardid = c.id AND s.reps > 0
              WHERE c.status = :active
                AND $sourcesql
           GROUP BY c.id, c.tags, c.sectionid",
            $params
        );
        $sectionnames = self::section_names($courseid);
        $learners = self::learners_by_card($courseid);
        $topics = [];
        foreach ($rows as $row) {
            $names = deck::split_tags((string)$row->tags);
            if (!$names) {
                $names = [$sectionnames[(int)$row->sectionid] ?? get_string('topic_untagged', 'block_spacedeck')];
            }
            foreach ($names as $name) {
                $key = core_text::strtolower($name);
                $topics[$key] ??= (object)[
                    'name' => $name, 'cards' => 0, 'states' => 0, 'stabilitysum' => 0.0,
                    'reviews' => 0, 'lapses' => 0, 'users' => [],
                ];
                $topic = $topics[$key];
                $topic->cards++;
                $topic->states += (int)$row->learners;
                $topic->stabilitysum += (float)$row->stabilitysum;
                $topic->reviews += (int)$row->reps;
                $topic->lapses += (int)$row->lapses;
                $topic->users += $learners[(int)$row->id] ?? [];
            }
        }
        return self::rank_topics($topics);
    }

    /**
     * Turn the gathered topic sums into report rows, worst first.
     *
     * @param stdClass[] $topics Sums keyed by lower case topic name.
     * @return stdClass[]
     */
    private static function rank_topics(array $topics): array {
        $report = [];
        foreach ($topics as $topic) {
            $learners = count($topic->users);
            if ($learners < self::MIN_LEARNERS || $topic->states === 0) {
                continue;
            }
            $stability = $topic->stabilitysum / $topic->states;
            $report[] = (object)[
                'name' => $topic->name,
                'cards' => $topic->cards,
                'learners' => $learners,
                'reviews' => $topic->reviews,
                'lapses' => $topic->lapses,
                'stability' => round($stability, 1),
                'lapserate' => $topic->reviews ? round($topic->lapses / $topic->reviews, 3) : 0.0,
                'level' => self::heat_level($stability),
            ];
        }
        usort($report, fn(stdClass $a, stdClass $b): int =>
            [$a->stability, -$a->lapserate, $a->name] <=> [$b->stability, -$b->lapserate, $b->name]);
        return array_slice($report, 0, self::TOPIC_LIMIT);
    }

    /**
     * Heat level of a mean stability: 0 is forgotten within a day, 4 lasts more than two months.
     *
     * @param float $stability Mean stability in days.
     * @return int
     */
    public static function heat_level(float $stability): int {
        foreach (self::HEAT_BOUNDS as $level => $bound) {
            if ($stability < $bound) {
                return $level;
            }
        }
        return count(self::HEAT_BOUNDS);
    }

    /**
     * Learners who studied each card of a course, used to count distinct learners per topic.
     *
     * @param int $courseid Course.
     * @return array<int, array<int, true>> User ids keyed by card id.
     */
    private static function learners_by_card(int $courseid): array {
        global $DB;
        $rs = $DB->get_recordset_sql(
            "SELECT s.id, s.cardid, s.userid
               FROM {block_spacedeck_state} s
               JOIN {block_spacedeck_cards} c ON c.id = s.cardid
              WHERE c.courseid = :courseid AND s.reps > 0",
            ['courseid' => $courseid]
        );
        $learners = [];
        foreach ($rs as $row) {
            $learners[(int)$row->cardid][(int)$row->userid] = true;
        }
        $rs->close();
        return $learners;
    }

    /**
     * Display names of the sections of a course.
     *
     * @param int $courseid Course.
     * @param bool $onlyvisible Whether to leave out sections the current user cannot open.
     * @return array<int, string> Names as plain text, keyed by section id.
     */
    public static function section_names(int $courseid, bool $onlyvisible = false): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $names = [];
        $modinfo = get_fast_modinfo($courseid);
        foreach ($modinfo->get_section_info_all() as $section) {
            if ($onlyvisible && !$section->uservisible) {
                continue;
            }
            $names[(int)$section->id] = html_entity_decode(get_section_name($courseid, $section), ENT_QUOTES, 'UTF-8');
        }
        return $names;
    }
}
