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

/**
 * SpaceDeck block: daily spaced-repetition review in the course sidebar and on the Dashboard.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_spacedeck\local\deck;

/**
 * Block class for SpaceDeck.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_spacedeck extends block_base {
    /** @var int Most courses listed in the Dashboard summary. */
    private const DASHBOARD_COURSE_LIMIT = 5;

    /**
     * Set the block title.
     *
     * @return void
     */
    public function init() {
        $this->title = get_string('blocktitle', 'block_spacedeck');
    }

    /**
     * Pages the block can be added to.
     *
     * @return array
     */
    public function applicable_formats() {
        return [
            'all' => false,
            'course-view' => true,
            'my' => true,
        ];
    }

    /**
     * One deck per course.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * The block has site-wide defaults.
     *
     * @return bool
     */
    public function has_config() {
        return true;
    }

    /**
     * Teachers can configure the deck of a course block.
     *
     * @return bool
     */
    public function instance_allow_config() {
        return true;
    }

    /**
     * Clean the instance configuration before saving it.
     *
     * Turning the pause off, or saving after a pause window has ended, moves learners' schedules past the pause so
     * that nothing counts as missed.
     *
     * @param stdClass $data Form data, without the config_ prefix.
     * @param bool $nolongerused Not used.
     * @return bool
     */
    public function instance_config_save($data, $nolongerused = false) {
        $previous = deck::resolve_config($this->config ?: null);
        $clean = deck::resolve_config($data);
        $courseid = $this->course_id();
        if ($courseid) {
            deck::settle_pauses($courseid, $previous, $clean, time());
        }
        // Stored as fixed decimals so the edit form selects the saved option again.
        $clean->targetretention = sprintf('%.2f', $clean->targetretention);
        $clean->masterythreshold = sprintf('%.2f', $clean->masterythreshold);
        $result = parent::instance_config_save($clean, $nolongerused);
        if ($courseid) {
            deck::purge_course_config($courseid);
        }
        return $result;
    }

    /**
     * Forget the cached deck settings of the course when the block is added.
     *
     * @return bool
     */
    public function instance_create() {
        $courseid = $this->course_id();
        if ($courseid) {
            deck::purge_course_config($courseid);
        }
        return true;
    }

    /**
     * Remove the course deck when the block is deleted from a course.
     *
     * @return bool
     */
    public function instance_delete() {
        $courseid = $this->course_id();
        if ($courseid) {
            deck::delete_course_cards($courseid);
        }
        return true;
    }

    /**
     * Build the block content for the current page.
     *
     * @return stdClass
     */
    public function get_content() {
        global $USER;

        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object)['text' => '', 'footer' => ''];

        if (!isloggedin() || isguestuser() || !get_config('block_spacedeck', 'enabled')) {
            return $this->content;
        }

        $courseid = $this->course_id();
        if ($courseid) {
            $this->content->text = $this->course_summary($courseid, (int)$USER->id);
        } else {
            $this->content->text = $this->dashboard_summary((int)$USER->id);
        }
        return $this->content;
    }

    /**
     * Course the block belongs to, or 0 when it is not placed in a course.
     *
     * @return int
     */
    private function course_id(): int {
        if (empty($this->instance->parentcontextid)) {
            return 0;
        }
        $parent = context::instance_by_id($this->instance->parentcontextid, IGNORE_MISSING);
        if (!$parent || $parent->contextlevel != CONTEXT_COURSE || $parent->instanceid == SITEID) {
            return 0;
        }
        return (int)$parent->instanceid;
    }

    /**
     * Sidebar summary for one course.
     *
     * @param int $courseid Course.
     * @param int $userid Current user.
     * @return string HTML.
     */
    private function course_summary(int $courseid, int $userid): string {
        $context = context_course::instance($courseid);
        $config = deck::resolve_config($this->config ?: null);
        $now = time();
        $html = '';

        if (has_capability('block/spacedeck:managecards', $context)) {
            $html .= $this->teacher_notes($courseid, $config, $now);
        }
        if (!has_capability('block/spacedeck:study', $context)) {
            return $html;
        }
        if (deck::is_frozen($config, $now)) {
            return $html . html_writer::div(
                get_string('frozennotice', 'block_spacedeck'),
                'alert alert-info mb-0 small',
                ['role' => 'status']
            );
        }

        $due = deck::due_by_course($userid, [$courseid], $now)[$courseid] ?? 0;
        $new = min(
            deck::new_remaining_today($userid, $courseid, $config, $now),
            deck::count_unseen($userid, $courseid, $config->deckmode)
        );
        $html .= $this->counter_row($due, $new);

        if ($config->examdate > $now) {
            $days = (int)ceil(($config->examdate - $now) / DAYSECS);
            $html .= html_writer::div(
                get_string('examcountdown', 'block_spacedeck', $days),
                'small text-body-secondary mt-2'
            );
        }
        if ($due === 0 && $new === 0) {
            $html .= html_writer::div(get_string('nothingdue', 'block_spacedeck'), 'small text-body-secondary mt-2');
        }
        return $html;
    }

    /**
     * Notes only course managers see: freeze state and cards waiting for approval.
     *
     * @param int $courseid Course.
     * @param stdClass $config Resolved instance configuration.
     * @param int $now Current time.
     * @return string HTML.
     */
    private function teacher_notes(int $courseid, stdClass $config, int $now): string {
        $notes = [];
        $notes[] = get_string('modeinuse', 'block_spacedeck', deck::modes()[$config->deckmode]);
        if (deck::is_frozen($config, $now)) {
            $notes[] = get_string('frozenteacher', 'block_spacedeck');
        }
        $awaiting = deck::count_awaiting_approval($courseid);
        if ($awaiting) {
            $notes[] = get_string('awaitingapproval', 'block_spacedeck', $awaiting);
        }
        $items = array_map(fn(string $note): string => html_writer::tag('li', $note), $notes);
        return html_writer::tag('ul', implode('', $items), ['class' => 'list-unstyled small text-body-secondary mb-2']);
    }

    /**
     * Two counters: cards due and new cards for today.
     *
     * @param int $due Cards due.
     * @param int $new New cards available today.
     * @return string HTML.
     */
    private function counter_row(int $due, int $new): string {
        $cells = '';
        foreach (['due' => $due, 'new' => $new] as $key => $value) {
            $number = html_writer::div((string)$value, 'fs-4 fw-semibold text-body');
            $label = html_writer::div(get_string('counter_' . $key, 'block_spacedeck'), 'small text-body-secondary');
            $cells .= html_writer::div($number . $label, 'col bg-body-tertiary border rounded p-2 text-center');
        }
        return html_writer::div($cells, 'row g-2 mx-0 block-spacedeck-counters');
    }

    /**
     * Dashboard summary: cards due in every enrolled course.
     *
     * @param int $userid Current user.
     * @return string HTML.
     */
    private function dashboard_summary(int $userid): string {
        $courses = enrol_get_my_courses(['id', 'fullname'], 'fullname ASC');
        $courseids = [];
        foreach ($courses as $course) {
            if (has_capability('block/spacedeck:study', context_course::instance($course->id))) {
                $courseids[] = (int)$course->id;
            }
        }
        $due = deck::due_by_course($userid, $courseids, time());
        if (!$due) {
            return html_writer::div(get_string('nothingduedashboard', 'block_spacedeck'), 'small text-body-secondary');
        }
        arsort($due);
        $html = html_writer::div(get_string('dashboardtotal', 'block_spacedeck', array_sum($due)), 'fw-semibold mb-2');
        $items = '';
        foreach (array_slice($due, 0, self::DASHBOARD_COURSE_LIMIT, true) as $courseid => $count) {
            $context = context_course::instance($courseid);
            $name = format_string($courses[$courseid]->fullname, true, ['context' => $context]);
            $link = html_writer::link(new moodle_url('/course/view.php', ['id' => $courseid]), $name);
            $badge = html_writer::span((string)$count, 'badge text-bg-primary rounded-pill');
            $items .= html_writer::tag(
                'li',
                $link . $badge,
                ['class' => 'list-group-item d-flex justify-content-between align-items-center bg-body']
            );
        }
        $html .= html_writer::tag('ul', $items, ['class' => 'list-group list-group-flush']);
        if (count($due) > self::DASHBOARD_COURSE_LIMIT) {
            $more = count($due) - self::DASHBOARD_COURSE_LIMIT;
            $html .= html_writer::div(get_string('dashboardmore', 'block_spacedeck', $more), 'small text-body-secondary mt-2');
        }
        return $html;
    }
}
