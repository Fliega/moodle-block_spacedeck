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

namespace block_spacedeck\event;

use coding_exception;
use core\event\base;
use moodle_url;

/**
 * Event triggered when a card is added to a course deck.
 *
 * Cards built from quiz mistakes are created by the system (userid 0, other['automatic'] true) and name the learner
 * who owns them as related user.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string source: curated, quiz_auto or student.
 *      - int questionid: question a quiz card was built from, or 0.
 *      - bool automatic: whether the card was created without a user action.
 * }
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_created extends base {
    /**
     * Set the basic properties of the event.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'block_spacedeck_cards';
    }

    /**
     * Localised name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventcardcreated', 'block_spacedeck');
    }

    /**
     * Description of what happened, for the logs.
     *
     * @return string
     */
    public function get_description() {
        $source = $this->other['source'];
        if (!empty($this->other['automatic'])) {
            return "A '{$source}' card with id '{$this->objectid}' was created automatically for the user with id " .
                "'{$this->relateduserid}' in the course with id '{$this->courseid}'.";
        }
        return "The user with id '{$this->userid}' created a '{$source}' card with id '{$this->objectid}' in the course " .
            "with id '{$this->courseid}'.";
    }

    /**
     * Link to the course where the card lives.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * Check the event data.
     *
     * @return void
     * @throws coding_exception When required data is missing.
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_COURSE) {
            throw new coding_exception('Context level must be CONTEXT_COURSE.');
        }
        if (!isset($this->other['source'])) {
            throw new coding_exception('The \'source\' value must be set in other.');
        }
    }

    /**
     * Restore mapping of the card id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'block_spacedeck_cards', 'restore' => 'block_spacedeck_card'];
    }

    /**
     * Restore mapping of the values in other.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['questionid' => ['db' => 'question', 'restore' => 'question']];
    }
}
