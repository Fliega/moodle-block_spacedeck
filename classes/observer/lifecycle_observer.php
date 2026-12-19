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
use core\event\course_deleted;
use core\event\course_restored;
use core\event\user_deleted;

/**
 * Removes deck data when a course or a user is deleted, and refreshes deck settings after a course restore.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lifecycle_observer {
    /**
     * Delete the cards and learner progress of a deleted course.
     *
     * @param course_deleted $event Course deleted event.
     * @return void
     */
    public static function course_deleted(course_deleted $event): void {
        deck::delete_course_cards((int)$event->objectid);
    }

    /**
     * Forget the cached deck settings of a course that was restored into, as the restore may add a block.
     *
     * @param course_restored $event Course restored event.
     * @return void
     */
    public static function course_restored(course_restored $event): void {
        deck::purge_course_config((int)$event->objectid);
    }

    /**
     * Delete everything a deleted user stored in decks.
     *
     * @param user_deleted $event User deleted event.
     * @return void
     */
    public static function user_deleted(user_deleted $event): void {
        deck::delete_user_data((int)$event->objectid);
    }
}
