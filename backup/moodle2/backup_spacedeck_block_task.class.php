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
 * Backup task of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/blocks/spacedeck/backup/moodle2/backup_spacedeck_stepslib.php');

/**
 * Backs up the course deck with the block: cards, and with user data the learners' progress, votes and reports.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_spacedeck_block_task extends backup_block_task {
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
        $this->add_step(new backup_spacedeck_block_structure_step('spacedeck_structure', 'spacedeck.xml'));
    }

    /**
     * No files in the block context: card files live in the course context and the structure step annotates them.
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
     * Links in card text are encoded by the course and activity tasks.
     *
     * @param string $content Content to encode.
     * @return string
     */
    public static function encode_content_links($content) {
        return $content;
    }
}
