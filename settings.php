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
 * Site-wide defaults for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_spacedeck\local\deck;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'block_spacedeck/intro',
        '',
        get_string('settings_intro', 'block_spacedeck')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_spacedeck/enabled',
        get_string('settings_enabled', 'block_spacedeck'),
        get_string('settings_enabled_desc', 'block_spacedeck'),
        1
    ));

    $settings->add(new admin_setting_heading(
        'block_spacedeck/defaults',
        get_string('settings_defaults', 'block_spacedeck'),
        get_string('settings_defaults_desc', 'block_spacedeck')
    ));

    $settings->add(new admin_setting_configselect(
        'block_spacedeck/defaultdeckmode',
        get_string('config_deckmode', 'block_spacedeck'),
        get_string('settings_deckmode_desc', 'block_spacedeck'),
        deck::MODE_HYBRID,
        deck::modes()
    ));

    $settings->add(new admin_setting_configselect(
        'block_spacedeck/defaulttargetretention',
        get_string('config_targetretention', 'block_spacedeck'),
        get_string('settings_targetretention_desc', 'block_spacedeck'),
        '0.90',
        deck::retention_options()
    ));

    $settings->add(new admin_setting_configselect(
        'block_spacedeck/defaultmasterythreshold',
        get_string('config_masterythreshold', 'block_spacedeck'),
        get_string('settings_masterythreshold_desc', 'block_spacedeck'),
        '0.80',
        deck::threshold_options()
    ));

    $settings->add(new admin_setting_configtext(
        'block_spacedeck/defaultnewperday',
        get_string('config_newperday', 'block_spacedeck'),
        get_string('settings_newperday_desc', 'block_spacedeck'),
        10,
        PARAM_INT,
        4
    ));

    $settings->add(new admin_setting_configtext(
        'block_spacedeck/promotevotes',
        get_string('settings_promotevotes', 'block_spacedeck'),
        get_string('settings_promotevotes_desc', 'block_spacedeck'),
        3,
        PARAM_INT,
        4
    ));
}
