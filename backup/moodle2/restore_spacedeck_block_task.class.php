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
 * Restore task of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/blocks/spacedeck/backup/moodle2/restore_spacedeck_stepslib.php');

/**
 * Restores the course deck that was backed up with the block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_spacedeck_block_task extends restore_block_task {
    /**
     * No settings of its own.
     *
     * @return void
     */
    protected function define_my_settings() {
    }

    /**
     * Add the deck structure step.
     *
     * @return void
     */
    protected function define_my_steps() {
        $this->add_step(new restore_spacedeck_block_structure_step('spacedeck_structure', 'spacedeck.xml'));
    }

    /**
     * No files in the block context: card files live in the course context and the structure step restores them.
     *
     * @return array
     */
    public function get_fileareas() {
        return [];
    }

    /**
     * The block settings hold no links.
     *
     * @return array
     */
    public function get_configdata_encoded_attributes() {
        return [];
    }

    /**
     * Card text where links to course pages and activities are decoded.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('block_spacedeck_cards', ['fronthtml', 'backhtml'], 'block_spacedeck_card'),
        ];
    }

    /**
     * No links of its own to decode.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [];
    }
}
