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

namespace block_spacedeck\observer;

use block_spacedeck\local\deck;
use block_spacedeck\task\extract_attempt;
use core\event\base;

/**
 * Listens to quiz attempts being finished, graded or regraded, and queues the card extraction.
 *
 * Moodle 4.5 grades an attempt when it is submitted. From Moodle 5.0 grading can follow later, signalled by
 * attempt_graded; attempts that are not graded yet are skipped by the extractor and picked up by that event.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_observer {
    /**
     * Queue the extraction for the attempt named by a quiz attempt event.
     *
     * Courses without a SpaceDeck block, or whose deck does not use quiz cards, are left alone at once.
     *
     * @param base $event attempt_submitted, attempt_graded, attempt_regraded or attempt_manual_grading_completed.
     * @return void
     */
    public static function attempt_changed(base $event): void {
        if (!get_config('block_spacedeck', 'enabled') || empty($event->courseid) || empty($event->objectid)) {
            return;
        }
        $config = deck::course_config((int)$event->courseid);
        if ($config === null || !in_array(deck::SOURCE_QUIZ, deck::sources_for_mode($config->deckmode), true)) {
            return;
        }
        extract_attempt::queue((int)$event->objectid);
    }
}
