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

namespace block_spacedeck\output;

use block_spacedeck\local\deck;
use block_spacedeck\local\insights;
use block_spacedeck\local\moderation;
use context_course;
use core\output\html_writer;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use moodle_url;
use stdClass;

/**
 * Sidebar widget: counters, exam readiness, streak, the inline player and the focus session.
 *
 * Built for one course, or for the Dashboard when the course id is 0.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_widget implements renderable, templatable {
    /** @var int Cards reviewed in the sidebar without opening the focus session. */
    public const INLINE_LIMIT = 5;

    /** @var int Cards loaded at a time in the focus session. */
    public const FOCUS_LIMIT = 20;

    /** @var int Most courses listed on the Dashboard. */
    public const DASHBOARD_COURSE_LIMIT = 5;

    /** @var int Course, or 0 on the Dashboard. */
    private int $courseid;

    /** @var int Current user. */
    private int $userid;

    /** @var stdClass|null Resolved deck settings of the course block, null on the Dashboard. */
    private ?stdClass $config;

    /** @var int Current time. */
    private int $now;

    /**
     * Widget for one user.
     *
     * @param int $courseid Course, or 0 on the Dashboard.
     * @param int $userid Current user.
     * @param stdClass|null $config Resolved deck settings of the course block, null on the Dashboard.
     * @param int $now Current time.
     */
    public function __construct(int $courseid, int $userid, ?stdClass $config, int $now) {
        $this->courseid = $courseid;
        $this->userid = $userid;
        $this->config = $config;
        $this->now = $now;
    }

    /**
     * Data for block_spacedeck/block_widget.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        if ($this->courseid && $this->config !== null) {
            return $this->export_course();
        }
        return $this->export_dashboard();
    }

    /**
     * Widget in a course.
     *
     * @return array
     */
    private function export_course(): array {
        $context = context_course::instance($this->courseid);
        $config = $this->config;
        $data = $this->base_data();
        $data['teacher'] = $this->teacher_data($context, $config);
        if (!has_capability('block/spacedeck:study', $context)) {
            return $data;
        }
        $data['canstudy'] = true;
        if (deck::is_frozen($config, $this->now)) {
            $data['frozen'] = true;
            return $data;
        }

        $due = deck::due_by_course($this->userid, [$this->courseid], $this->now)[$this->courseid] ?? 0;
        $new = min(
            deck::new_remaining_today($this->userid, $this->courseid, $config, $this->now),
            deck::count_unseen($this->userid, $this->courseid, $config->deckmode)
        );
        $takescards = in_array(deck::SOURCE_STUDENT, deck::sources_for_mode($config->deckmode), true);
        // Votes decide nothing where only teachers approve cards, so no one is asked for them there.
        $promotevotes = $takescards ? deck::promote_votes() : 0;
        $readiness = insights::readiness($this->userid, $this->courseid, $config, $this->now);
        $percent = (int)round($readiness['readiness'] * 100);
        $data += [
            'due' => $due,
            'new' => $new,
            'hascards' => $due + $new > 0,
            'readiness' => $readiness['cards'] ? [
                'percent' => $percent,
                'studied' => $readiness['studied'],
                'cards' => $readiness['cards'],
                'tone' => $percent >= (int)round($config->targetretention * 100) ? 'success' :
                    ($percent >= 50 ? 'warning' : 'danger'),
            ] : null,
            'streak' => $this->streak_data([$this->courseid]),
            'examdays' => $config->examdate > $this->now ? insights::days_until($config->examdate, $this->now) : 0,
            'cansuggest' => $takescards && has_capability('block/spacedeck:submitcards', $context),
            'promotevotes' => $promotevotes,
            'canvote' => $promotevotes > 0,
            'tovote' => $promotevotes ? deck::count_awaiting_vote($this->courseid, $this->userid) : 0,
            'focus' => $this->focus_data(
                insights::section_names($this->courseid, !has_capability('block/spacedeck:managecards', $context)),
                deck::study_tags($this->userid, $this->courseid, $config),
                $context
            ),
        ];
        $data['player'] = $this->player_data(self::INLINE_LIMIT, false);
        return $data;
    }

    /**
     * Widget on the Dashboard: cards due in every course the user studies.
     *
     * @return array
     */
    private function export_dashboard(): array {
        $data = $this->base_data();
        $data['isdashboard'] = true;
        $data['canstudy'] = true;

        $courses = enrol_get_my_courses(['id', 'fullname'], 'fullname ASC');
        $courseids = [];
        foreach ($courses as $course) {
            if (has_capability('block/spacedeck:study', context_course::instance((int)$course->id))) {
                $courseids[] = (int)$course->id;
            }
        }
        $due = deck::due_by_course($this->userid, $courseids, $this->now);
        arsort($due);
        $list = [];
        foreach (array_slice($due, 0, self::DASHBOARD_COURSE_LIMIT, true) as $courseid => $count) {
            $list[] = [
                'name' => format_string($courses[$courseid]->fullname, true, [
                    'context' => context_course::instance($courseid),
                    'escape' => false,
                ]),
                'url' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
                'due' => $count,
            ];
        }
        $total = array_sum($due);
        $data += [
            'due' => $total,
            'hascards' => $total > 0,
            'courses' => $list,
            'morecourses' => max(0, count($due) - self::DASHBOARD_COURSE_LIMIT),
            'streak' => $courseids ? $this->streak_data([]) : null,
            'focus' => $this->focus_data([]),
        ];
        $data['player'] = $this->player_data(self::INLINE_LIMIT, false);
        return $data;
    }

    /**
     * Values every variant of the widget has.
     *
     * @return array
     */
    private function base_data(): array {
        return [
            'rootid' => html_writer::random_id('block-spacedeck-'),
            'courseid' => $this->courseid,
            'isdashboard' => false,
            'canstudy' => false,
            'frozen' => false,
            'teacher' => null,
        ];
    }

    /**
     * Notes and links only course managers see.
     *
     * @param context_course $context Course context.
     * @param stdClass $config Resolved deck settings.
     * @return array|null
     */
    private function teacher_data(context_course $context, stdClass $config): ?array {
        $canmanage = has_capability('block/spacedeck:managecards', $context);
        $cananalyse = has_capability('block/spacedeck:viewanalytics', $context);
        if (!$canmanage && !$cananalyse) {
            return null;
        }
        $moderation = new moderation($this->courseid, $this->userid);
        $params = ['courseid' => $this->courseid];
        return [
            'mode' => deck::modes()[$config->deckmode],
            'frozen' => deck::is_frozen($config, $this->now),
            'awaiting' => $canmanage ? deck::count_awaiting_approval($this->courseid) : 0,
            'openflags' => $canmanage ? $moderation->count_open_flags() : 0,
            'manageurl' => $canmanage ? (new moodle_url('/blocks/spacedeck/manage_deck.php', $params))->out(false) : null,
            'memoryurl' => $cananalyse ?
                (new moodle_url('/blocks/spacedeck/manage_deck.php', $params + ['tab' => 'memory']))->out(false) : null,
        ];
    }

    /**
     * Streak of the user.
     *
     * @param int[] $courseids Courses, or empty for all.
     * @return array
     */
    private function streak_data(array $courseids): array {
        $streak = insights::streak($this->userid, $courseids, $this->now);
        return ['days' => $streak['days'], 'today' => $streak['today'], 'active' => $streak['days'] > 0];
    }

    /**
     * Data of the player partial.
     *
     * @param int $limit Cards loaded at a time.
     * @param bool $keyboard Whether keyboard shortcuts are on.
     * @return array
     */
    private function player_data(int $limit, bool $keyboard): array {
        return [
            'courseid' => $this->courseid,
            'limit' => $limit,
            'keyboard' => $keyboard,
            'showcourse' => $this->courseid === 0,
            'idprefix' => $keyboard ? 'focus' : 'inline',
        ];
    }

    /**
     * Data of the focus session, rendered into a template element and opened in a modal.
     *
     * @param string[] $sections Section names keyed by id, empty on the Dashboard.
     * @param string[] $tags Tags of the cards the learner can study, empty on the Dashboard.
     * @param context_course|null $context Course context, null on the Dashboard.
     * @return array
     */
    private function focus_data(array $sections, array $tags = [], ?context_course $context = null): array {
        $options = [];
        foreach ($sections as $id => $name) {
            $options[] = ['id' => $id, 'name' => $name];
        }
        $tagoptions = [];
        foreach ($tags as $tag) {
            $tagoptions[] = [
                'value' => $tag,
                'name' => deck::plain_name($tag, $context),
            ];
        }
        return [
            'sections' => $options,
            'hassections' => count($options) > 1,
            'tags' => $tagoptions,
            'hastags' => (bool)$tagoptions,
            'hasfilters' => count($options) > 1 || $tagoptions !== [],
            'player' => $this->player_data(self::FOCUS_LIMIT, true),
        ];
    }
}
