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

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat steps and page names for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends beside the SpaceDeck block
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Sends a dialogue with an ended session, waits for the message about it and closes the message.
     *
     * One step, because the browser tests stop at an open error message after each step.
     *
     * @When I press :button in the SpaceDeck dialogue and close the message about the ended session
     * @param string $button Text of the button.
     */
    public function i_press_and_close_the_message(string $button): void {
        $xpath = json_encode("//div[contains(@class, 'modal') and contains(@class, 'show')]//button[normalize-space() = "
            . behat_context_helper::escape($button) . ']');
        $this->execute_script("document.evaluate($xpath, document, null, 9, null).singleNodeValue.click();");
        $text = '';
        for ($i = 0; $i < 100 && $text === ''; $i++) {
            usleep(100000);
            $text = (string)$this->evaluate_script("(() => {
                const message = document.querySelector('.moodle-exception-message');
                const text = message ? message.textContent.trim() : '';
                if (text) {
                    message.closest('.moodle-dialogue-base').querySelector('.closebutton').click();
                    message.closest('.moodle-dialogue-base').remove();
                }
                return text;
            })()");
        }
        if (strpos($text, 'Web service is not available') === false) {
            throw new ExpectationException("Another message: '$text'", $this->getSession());
        }
    }
}
