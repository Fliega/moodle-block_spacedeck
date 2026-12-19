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
 * Event observers of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\block_spacedeck\observer\quiz_observer::attempt_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_graded',
        'callback' => '\block_spacedeck\observer\quiz_observer::attempt_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_regraded',
        'callback' => '\block_spacedeck\observer\quiz_observer::attempt_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_manual_grading_completed',
        'callback' => '\block_spacedeck\observer\quiz_observer::attempt_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\block_spacedeck\observer\lifecycle_observer::course_deleted',
    ],
    [
        'eventname' => '\core\event\course_restored',
        'callback' => '\block_spacedeck\observer\lifecycle_observer::course_restored',
    ],
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => '\block_spacedeck\observer\lifecycle_observer::user_deleted',
    ],
];
