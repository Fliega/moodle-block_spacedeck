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
 * Event triggered when a teacher deletes a card from the course deck.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string source: curated, quiz_auto or student.
 * }
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_deleted extends base {
    /**
     * Set the basic properties of the event.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'block_spacedeck_cards';
    }

    /**
     * Localised name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventcarddeleted', 'block_spacedeck');
    }

    /**
     * Description of what happened, for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' deleted the '{$this->other['source']}' card with id '{$this->objectid}' " .
            "from the course with id '{$this->courseid}'.";
    }

    /**
     * Link to the deck management page.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $this->courseid]);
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
     * Values in other need no mapping.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
