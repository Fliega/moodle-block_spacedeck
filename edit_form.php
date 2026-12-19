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
 * Instance settings form for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_spacedeck\local\deck;

/**
 * Deck settings: three essentials up front, exam lockdown and fine tuning folded away.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_spacedeck_edit_form extends block_edit_form {
    /**
     * Add the deck settings to the block form.
     *
     * @param MoodleQuickForm $mform The form.
     * @return void
     */
    protected function specific_definition($mform) {
        $parent = context::instance_by_id($this->block->instance->parentcontextid, IGNORE_MISSING);
        if (!$parent || $parent->contextlevel != CONTEXT_COURSE || $parent->instanceid == SITEID) {
            $mform->addElement('header', 'spacedeckheader', get_string('config_deck', 'block_spacedeck'));
            $mform->addElement('static', 'spacedeckdashboard', '', get_string('config_dashboardnote', 'block_spacedeck'));
            return;
        }

        $defaults = deck::site_defaults();
        $this->add_deck_section($mform, $defaults);
        $this->add_lockdown_section($mform);
        $this->add_tuning_section($mform, $defaults);
    }

    /**
     * Essential settings: deck mode, target retention and exam date.
     *
     * @param MoodleQuickForm $mform The form.
     * @param stdClass $defaults Site defaults.
     * @return void
     */
    private function add_deck_section(MoodleQuickForm $mform, stdClass $defaults): void {
        $mform->addElement('header', 'spacedeckheader', get_string('config_deck', 'block_spacedeck'));
        $mform->setExpanded('spacedeckheader');
        $mform->addElement('static', 'spacedeckintro', '', get_string('config_deckintro', 'block_spacedeck'));

        $mform->addElement('select', 'config_deckmode', get_string('config_deckmode', 'block_spacedeck'), deck::modes());
        $mform->setDefault('config_deckmode', $defaults->deckmode);
        $mform->addHelpButton('config_deckmode', 'config_deckmode', 'block_spacedeck');

        $mform->addElement(
            'select',
            'config_targetretention',
            get_string('config_targetretention', 'block_spacedeck'),
            deck::retention_options()
        );
        $mform->setDefault('config_targetretention', sprintf('%.2f', $defaults->targetretention));
        $mform->addHelpButton('config_targetretention', 'config_targetretention', 'block_spacedeck');

        $mform->addElement(
            'date_selector',
            'config_examdate',
            get_string('config_examdate', 'block_spacedeck'),
            ['optional' => true]
        );
        $mform->addHelpButton('config_examdate', 'config_examdate', 'block_spacedeck');
    }

    /**
     * Exam lockdown: pause the deck now or during a date window.
     *
     * @param MoodleQuickForm $mform The form.
     * @return void
     */
    private function add_lockdown_section(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'spacedecklockdown', get_string('config_lockdown', 'block_spacedeck'));
        $mform->setExpanded('spacedecklockdown', !empty($this->block->config->freezenow));

        $mform->addElement(
            'advcheckbox',
            'config_freezenow',
            get_string('config_freezenow', 'block_spacedeck'),
            get_string('config_freezenowlabel', 'block_spacedeck')
        );
        $mform->addHelpButton('config_freezenow', 'config_freezenow', 'block_spacedeck');

        $mform->addElement(
            'date_time_selector',
            'config_freezestart',
            get_string('config_freezestart', 'block_spacedeck'),
            ['optional' => true]
        );
        $mform->addElement(
            'date_time_selector',
            'config_freezeend',
            get_string('config_freezeend', 'block_spacedeck'),
            ['optional' => true]
        );
        $mform->addHelpButton('config_freezestart', 'config_freezestart', 'block_spacedeck');
    }

    /**
     * Fine tuning: mastery threshold and new cards a day.
     *
     * @param MoodleQuickForm $mform The form.
     * @param stdClass $defaults Site defaults.
     * @return void
     */
    private function add_tuning_section(MoodleQuickForm $mform, stdClass $defaults): void {
        $mform->addElement('header', 'spacedecktuning', get_string('config_tuning', 'block_spacedeck'));
        $mform->setExpanded('spacedecktuning', false);

        $mform->addElement(
            'select',
            'config_masterythreshold',
            get_string('config_masterythreshold', 'block_spacedeck'),
            deck::threshold_options()
        );
        $mform->setDefault('config_masterythreshold', sprintf('%.2f', $defaults->masterythreshold));
        $mform->addHelpButton('config_masterythreshold', 'config_masterythreshold', 'block_spacedeck');

        $mform->addElement('text', 'config_newperday', get_string('config_newperday', 'block_spacedeck'), ['size' => 4]);
        $mform->setType('config_newperday', PARAM_INT);
        $mform->setDefault('config_newperday', $defaults->newperday);
        $mform->addHelpButton('config_newperday', 'config_newperday', 'block_spacedeck');
    }

    /**
     * Check the lockdown window and the daily new card limit.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $start = (int)($data['config_freezestart'] ?? 0);
        $end = (int)($data['config_freezeend'] ?? 0);
        if (($start && !$end) || (!$start && $end)) {
            $errors['config_freezeend'] = get_string('error_freezepair', 'block_spacedeck');
        } else if ($start && $end <= $start) {
            $errors['config_freezeend'] = get_string('error_freezeorder', 'block_spacedeck');
        }
        if (isset($data['config_newperday'])) {
            $newperday = (int)$data['config_newperday'];
            if ($newperday < 0 || $newperday > deck::NEW_PER_DAY_MAX) {
                $errors['config_newperday'] = get_string('error_newperday', 'block_spacedeck', deck::NEW_PER_DAY_MAX);
            }
        }
        return $errors;
    }
}
