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
 * Library callbacks of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_spacedeck\local\card_access;
use block_spacedeck\local\card_files;
use block_spacedeck\local\deck;

/**
 * Serve the files shown on shared cards.
 *
 * Teachers who manage the deck see the files of every card. Learners see them on the cards they may study or vote on,
 * and not while the deck is paused.
 *
 * @param stdClass $course Course.
 * @param stdClass|null $birecord Block instance, null as card files live in the course context.
 * @param context $context Context of the file.
 * @param string $filearea File area.
 * @param array $args Item id, path and file name.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options Sending options.
 * @return bool False when the file cannot be served; otherwise the file is sent and the script ends.
 */
function block_spacedeck_pluginfile(
    $course,
    $birecord,
    $context,
    $filearea,
    $args,
    $forcedownload,
    array $options = []
) {
    global $DB, $USER;
    if ($context->contextlevel != CONTEXT_COURSE || !in_array($filearea, card_files::AREAS, true)) {
        return false;
    }
    require_course_login($course);

    $cardid = (int)array_shift($args);
    $card = $DB->get_record('block_spacedeck_cards', ['id' => $cardid, 'courseid' => (int)$course->id]);
    if (!$card || !block_spacedeck_can_see_card_files($card, $context, (int)$USER->id)) {
        return false;
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'block_spacedeck', $filearea, $cardid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, DAYSECS, 0, $forcedownload, $options);
}

/**
 * Whether a user may see the files of a card.
 *
 * @param stdClass $card Card record.
 * @param context $context Course context.
 * @param int $userid User.
 * @return bool
 */
function block_spacedeck_can_see_card_files(stdClass $card, context $context, int $userid): bool {
    if (has_capability('block/spacedeck:managecards', $context)) {
        return true;
    }
    if (!get_config('block_spacedeck', 'enabled') || !has_capability('block/spacedeck:study', $context)) {
        return false;
    }
    $config = deck::course_config((int)$card->courseid);
    return $config !== null
        && !deck::is_frozen($config, time())
        && card_access::is_visible($card, $userid, $config);
}
