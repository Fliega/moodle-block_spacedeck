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

namespace block_spacedeck\local;

use context;
use context_course;

/**
 * Pictures and other files shown on the two sides of shared cards.
 *
 * Files live in the course context under the card id, in one area per side, and the card text refers to them
 * through the usual pluginfile placeholder like any other Moodle text. Cards from the question bank, Moodle XML
 * files and the card editor use them; personal quiz cards keep pointing at their quiz attempt instead.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_files {
    /** @var string File area of the prompt side. */
    public const AREA_FRONT = 'front';

    /** @var string File area of the answer side. */
    public const AREA_BACK = 'back';

    /** @var string[] Both areas. */
    public const AREAS = [self::AREA_FRONT, self::AREA_BACK];

    /**
     * Options of the card editor and of saving its files.
     *
     * @param context_course $context Course context.
     * @return array
     */
    public static function editor_options(context_course $context): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->libdir . '/formslib.php');
        $course = get_course((int)$context->instanceid);
        return [
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes, $course->maxbytes),
            'noclean' => false,
            'trusttext' => false,
            'subdirs' => false,
            'context' => $context,
        ];
    }

    /**
     * Store files for one side of a card, replacing nothing that is already there.
     *
     * @param context_course $context Course context.
     * @param int $cardid Card.
     * @param string $area AREA_FRONT or AREA_BACK.
     * @param string[] $files File content keyed by path and name, such as "/diagram.png".
     * @return void
     */
    public static function add(context_course $context, int $cardid, string $area, array $files): void {
        $fs = get_file_storage();
        foreach ($files as $pathname => $content) {
            $filepath = dirname('/' . ltrim((string)$pathname, '/'));
            $filepath = $filepath === '/' ? '/' : rtrim($filepath, '/') . '/';
            $filename = basename((string)$pathname);
            if ($fs->file_exists($context->id, 'block_spacedeck', $area, $cardid, $filepath, $filename)) {
                continue;
            }
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'block_spacedeck',
                'filearea' => $area,
                'itemid' => $cardid,
                'filepath' => $filepath,
                'filename' => $filename,
            ], $content);
        }
    }

    /**
     * Copy stored files, such as those of a question, to one side of a card.
     *
     * @param context_course $context Course context.
     * @param int $cardid Card.
     * @param string $area AREA_FRONT or AREA_BACK.
     * @param array $source Location of the files: contextid, component, filearea and itemid.
     * @return void
     */
    public static function copy(context_course $context, int $cardid, string $area, array $source): void {
        $fs = get_file_storage();
        $files = $fs->get_area_files(
            (int)$source['contextid'],
            (string)$source['component'],
            (string)$source['filearea'],
            (int)$source['itemid'],
            'filepath, filename',
            false
        );
        foreach ($files as $file) {
            if ($fs->file_exists($context->id, 'block_spacedeck', $area, $cardid, $file->get_filepath(), $file->get_filename())) {
                continue;
            }
            $fs->create_file_from_storedfile([
                'contextid' => $context->id,
                'component' => 'block_spacedeck',
                'filearea' => $area,
                'itemid' => $cardid,
            ], $file);
        }
    }

    /**
     * Card text with file links that work in the browser and the app.
     *
     * @param string $html Card side as stored.
     * @param context $context Course context.
     * @param string $area AREA_FRONT or AREA_BACK.
     * @param int $cardid Card.
     * @return string
     */
    public static function rewrite(string $html, context $context, string $area, int $cardid): string {
        if (!str_contains($html, '@@PLUGINFILE@@')) {
            return $html;
        }
        return file_rewrite_pluginfile_urls($html, 'pluginfile.php', $context->id, 'block_spacedeck', $area, $cardid);
    }

    /**
     * Delete the files of cards that are about to be deleted.
     *
     * @param string $where SQL condition on block_spacedeck_cards, as given to deck::delete_cards_where().
     * @param array $params Its parameters.
     * @return void
     */
    public static function delete_where(string $where, array $params): void {
        global $DB;
        $courseids = $DB->get_fieldset_sql("SELECT DISTINCT courseid FROM {block_spacedeck_cards} WHERE $where", $params);
        $fs = get_file_storage();
        foreach ($courseids as $courseid) {
            $context = context_course::instance((int)$courseid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            $itemids = "IN (SELECT id FROM {block_spacedeck_cards} WHERE courseid = :sdcourseid AND ($where))";
            foreach (self::AREAS as $area) {
                $fs->delete_area_files_select(
                    $context->id,
                    'block_spacedeck',
                    $area,
                    $itemids,
                    $params + ['sdcourseid' => (int)$courseid]
                );
            }
        }
    }
}
