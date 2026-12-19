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
 * Behat data generator for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_spacedeck_generator extends behat_generator_base {
    /**
     * Entities Behat scenarios can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'decks' => [
                'singular' => 'deck',
                'datagenerator' => 'deck',
                'required' => ['course'],
                'switchids' => ['course' => 'courseid'],
            ],
            'cards' => [
                'singular' => 'card',
                'datagenerator' => 'card',
                'required' => ['course', 'fronthtml', 'backhtml'],
                'switchids' => ['course' => 'courseid', 'creator' => 'creatorid', 'owner' => 'ownerid'],
            ],
            'memory states' => [
                'singular' => 'memory state',
                'datagenerator' => 'memory_state',
                'required' => ['card', 'user', 'nextdue'],
                'switchids' => ['card' => 'cardid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Turn a section number into the id of that section of the card's course, naming the section when asked.
     *
     * @param array $data Card data with courseid, an optional section number and an optional sectionname.
     * @return array
     */
    protected function preprocess_card(array $data): array {
        global $DB;
        if (isset($data['section'])) {
            $section = $DB->get_record(
                'course_sections',
                ['course' => $data['courseid'], 'section' => (int)$data['section']],
                'id, name',
                MUST_EXIST
            );
            if (!empty($data['sectionname']) && $section->name !== $data['sectionname']) {
                $DB->set_field('course_sections', 'name', $data['sectionname'], ['id' => $section->id]);
                rebuild_course_cache((int)$data['courseid'], true);
            }
            $data['sectionid'] = (int)$section->id;
        }
        unset($data['section'], $data['sectionname']);
        return $data;
    }

    /**
     * Resolve a creator username to a user id.
     *
     * @param string $username Username.
     * @return int
     */
    protected function get_creator_id(string $username): int {
        return $this->get_user_id($username);
    }

    /**
     * Resolve an owner username to a user id.
     *
     * @param string $username Username.
     * @return int
     */
    protected function get_owner_id(string $username): int {
        return $this->get_user_id($username);
    }

    /**
     * Resolve a card by the text of its prompt side.
     *
     * @param string $fronthtml Prompt side as stored.
     * @return int
     */
    protected function get_card_id(string $fronthtml): int {
        global $DB;
        $select = $DB->sql_compare_text('fronthtml') . ' = ' . $DB->sql_compare_text(':front');
        return (int)$DB->get_field_select('block_spacedeck_cards', 'id', $select, ['front' => $fronthtml], MUST_EXIST);
    }
}
