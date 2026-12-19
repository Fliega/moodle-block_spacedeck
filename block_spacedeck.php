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
use block_spacedeck\output\block_widget;

/**
 * Block class for SpaceDeck.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_spacedeck extends block_base {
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
        $config = $courseid ? deck::resolve_config($this->config ?: null) : null;
        $widget = new block_widget($courseid, (int)$USER->id, $config, time());
        $output = $this->page->get_renderer('core');
        $this->content->text = $output->render_from_template('block_spacedeck/block_widget', $widget->export_for_template($output));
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
}
