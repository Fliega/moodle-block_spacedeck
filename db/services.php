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
 * Web services of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'block_spacedeck_get_queue' => [
        'classname' => \block_spacedeck\external\get_queue::class,
        'description' => 'Cards the current user should study next, in one course or across all their courses.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:study',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'block_spacedeck_submit_review' => [
        'classname' => \block_spacedeck\external\submit_review::class,
        'description' => 'Record the current user\'s rating of a card and return when it comes back.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:study',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'block_spacedeck_import_cards' => [
        'classname' => \block_spacedeck\external\import_cards::class,
        'description' => 'Add cards to a course deck, or suggest cards as a learner.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:managecards, block/spacedeck:submitcards',
    ],
    'block_spacedeck_import_questions' => [
        'classname' => \block_spacedeck\external\import_questions::class,
        'description' => 'Turn the questions of a question bank category into cards of a course deck.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:managecards',
    ],
    'block_spacedeck_flag_card' => [
        'classname' => \block_spacedeck\external\flag_card::class,
        'description' => 'Report a problem with a card to the teacher.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:study',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'block_spacedeck_vote_card' => [
        'classname' => \block_spacedeck\external\vote_card::class,
        'description' => 'Vote for a card suggested by a classmate, or take the vote back.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:study',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'block_spacedeck_get_suggestions' => [
        'classname' => \block_spacedeck\external\get_suggestions::class,
        'description' => 'Cards suggested by learners that are waiting for votes or approval.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'block/spacedeck:study',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
];
