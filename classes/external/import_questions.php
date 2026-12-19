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

namespace block_spacedeck\external;

use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;
use block_spacedeck\local\question_bank_import;
use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use moodle_exception;

/**
 * Web service turning the questions of a question bank category into shared cards of a course deck.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course whose deck receives the cards'),
            'categoryid' => new external_value(PARAM_INT, 'Question category'),
            'subcategories' => new external_value(PARAM_BOOL, 'Include the questions of subcategories', VALUE_DEFAULT, false),
            'tags' => new external_value(PARAM_TEXT, 'Comma separated tags for every new card', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Add cards for the questions of a category that are not in the deck yet.
     *
     * @param int $courseid Course.
     * @param int $categoryid Question category.
     * @param bool $subcategories Whether to include subcategories.
     * @param string $tags Tags for every new card.
     * @return array
     * @throws moodle_exception When SpaceDeck is off, the course has no deck or the category cannot be used.
     */
    public static function execute(int $courseid, int $categoryid, bool $subcategories = false, string $tags = ''): array {
        global $USER;
        [
            'courseid' => $courseid,
            'categoryid' => $categoryid,
            'subcategories' => $subcategories,
            'tags' => $tags,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'categoryid' => $categoryid,
            'subcategories' => $subcategories,
            'tags' => $tags,
        ]);
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/spacedeck:managecards', $context);
        if (!get_config('block_spacedeck', 'enabled')) {
            throw new moodle_exception('error_disabled', 'block_spacedeck');
        }
        if (deck::course_config($courseid) === null) {
            throw new moodle_exception('error_nodeck', 'block_spacedeck');
        }

        $import = new question_bank_import($courseid);
        [$cards, $existing, $left] = $import->convert($categoryid, $subcategories, $tags, card_importer::MAX_CARDS);
        $importer = new card_importer($courseid);
        [$valid, $errors] = $importer->check($cards);
        $ids = $valid ? $importer->save($valid, deck::SOURCE_CURATED, deck::STATUS_ACTIVE, (int)$USER->id, time()) : [];
        return [
            'created' => count($ids),
            'existing' => $existing,
            'remaining' => $left,
            'cardids' => $ids,
            'errors' => $errors,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'created' => new external_value(PARAM_INT, 'Cards added'),
            'existing' => new external_value(PARAM_INT, 'Questions skipped because the deck already has them'),
            'remaining' => new external_value(PARAM_INT, 'Questions left for another run, beyond the most cards at once'),
            'cardids' => new external_multiple_structure(new external_value(PARAM_INT, 'New card id')),
            'errors' => new external_multiple_structure(new external_single_structure([
                'row' => new external_value(PARAM_INT, 'Number of the question in the run, counting from 1'),
                'message' => new external_value(PARAM_TEXT, 'Why the question was skipped'),
            ])),
        ]);
    }
}
