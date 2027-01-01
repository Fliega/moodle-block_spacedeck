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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');


/**
 * Behat steps and page names for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_spacedeck extends behat_base {
    /**
     * Pages of the plugin that take a course short name.
     *
     * Recognised page names are:
     * | Manage deck   | Course short name | The cards tab of the deck page   |
     * | Reports       | Course short name | The reports tab of the deck page |
     * | Import        | Course short name | The import tab of the deck page  |
     * | Class memory  | Course short name | The class memory tab             |
     *
     * @param string $type Page name.
     * @param string $identifier Course short name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $tabs = [
            'manage deck' => 'cards',
            'reports' => 'reports',
            'import' => 'import',
            'class memory' => 'memory',
        ];
        $key = core_text::strtolower($type);
        if (!isset($tabs[$key])) {
            throw new Exception('Unrecognised SpaceDeck page type "' . $type . '"');
        }
        $courseid = $this->get_course_id($identifier);
        if (!$courseid) {
            throw new Exception('The specified course with shortname, fullname, or idnumber "' . $identifier . '" does not exist');
        }
        return new moodle_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $courseid, 'tab' => $tabs[$key]]);
    }

    /**
     * Parts of the pages that steps can name.
     *
     * | Suggestion | Prompt side of the card | One card in the window with the suggestions |
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        return [
            new behat_component_named_selector('Suggestion', [
                "//li[@data-region='suggestion'][contains(normalize-space(.), %locator%)]",
            ]),
        ];
    }

    /**
     * Puts the keyboard on the vote button of one card, as the Tab key does.
     *
     * @When I focus the vote button of the suggestion :front
     * @param string $front Prompt side of the card.
     */
    public function i_focus_the_vote_button(string $front): void {
        $this->find_vote_button($front)->focus();
    }

    /**
     * Checks that the keyboard is still on the vote button of one card.
     *
     * @Then the vote button of the suggestion :front should have the focus
     * @param string $front Prompt side of the card.
     */
    public function the_vote_button_has_focus(string $front): void {
        $id = $this->find_vote_button($front)->getAttribute('aria-describedby');
        if ($this->evaluate_script("document.activeElement.getAttribute('aria-describedby')") !== $id) {
            throw new Exception('The focus has left the vote button');
        }
    }

    /**
     * Vote button of one card in the open window.
     *
     * @param string $front Prompt side of the card.
     * @return \Behat\Mink\Element\NodeElement
     */
    private function find_vote_button(string $front): \Behat\Mink\Element\NodeElement {
        $text = behat_context_helper::escape($front);
        return $this->find('xpath', "//li[@data-region='suggestion'][contains(., $text)]//button[@data-action='vote']");
    }

    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends beside the SpaceDeck block
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Another teacher changes a card while a page that shows it is open in the browser.
     *
     * @Given another teacher uses :action on the card :front of the SpaceDeck deck
     * @param string $action One of approve, hide, show or delete.
     * @param string $front Prompt side of the card.
     */
    public function another_teacher_uses(string $action, string $front): void {
        global $DB;
        $where = $DB->sql_compare_text('fronthtml', 255) . ' = ' . $DB->sql_compare_text(':front', 255);
        $card = $DB->get_record_select('block_spacedeck_cards', $where, ['front' => $front], '*', MUST_EXIST);
        $moderation = new \block_spacedeck\local\moderation((int)$card->courseid, (int)get_admin()->id);
        $moderation->apply($action, (int)$card->id);
    }
}
