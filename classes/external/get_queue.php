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

use block_spacedeck\local\card_access;
use block_spacedeck\local\card_files;
use block_spacedeck\local\deck;
use block_spacedeck\local\queue;
use block_spacedeck\scheduler\fsrs_engine;
use context_course;
use context_user;
use core_external\external_api;
use core_external\external_format_value;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use core_external\util;
use moodle_exception;
use stdClass;

/**
 * Web service returning the cards a learner should study next, in one course or across all their courses.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_queue extends external_api {
    /** @var int Cards returned when the caller does not ask for a number. */
    public const DEFAULT_LIMIT = 20;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(
                PARAM_INT,
                'Course whose deck to study, or 0 for every course of the user (Dashboard)',
                VALUE_DEFAULT,
                0
            ),
            'sectionid' => new external_value(
                PARAM_INT,
                'Only cards linked to this course section, or 0 for all. Ignored when courseid is 0',
                VALUE_DEFAULT,
                0
            ),
            'limit' => new external_value(
                PARAM_INT,
                'Most cards to return, 1 to ' . queue::MAX_LIMIT,
                VALUE_DEFAULT,
                self::DEFAULT_LIMIT
            ),
            'tag' => new external_value(
                PARAM_TEXT,
                'Only cards with this tag, ignoring case, or empty for all. Ignored when courseid is 0',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Next cards for the current user.
     *
     * @param int $courseid Course, or 0 for all the user's courses.
     * @param int $sectionid Section filter, or 0.
     * @param int $limit Most cards.
     * @param string $tag Tag filter, or ''.
     * @return array
     */
    public static function execute(
        int $courseid = 0,
        int $sectionid = 0,
        int $limit = self::DEFAULT_LIMIT,
        string $tag = ''
    ): array {
        global $USER;
        [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
            'limit' => $limit,
            'tag' => $tag,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
            'limit' => $limit,
            'tag' => $tag,
        ]);
        $userid = (int)$USER->id;
        $now = time();

        if ($courseid) {
            $context = context_course::instance($courseid);
            self::validate_context($context);
            $config = card_access::require_deck($context);
            if (deck::is_frozen($config, $now)) {
                return ['courseid' => $courseid, 'frozen' => true, 'duecount' => 0, 'newcount' => 0, 'cards' => []];
            }
            $configs = [$courseid => $config];
        } else {
            self::validate_context(context_user::instance($userid));
            if (!get_config('block_spacedeck', 'enabled')) {
                throw new moodle_exception('error_disabled', 'block_spacedeck');
            }
            $configs = self::dashboard_decks($now);
            $sectionid = 0;
            $tag = '';
        }

        $result = queue::build($userid, $configs, $now, $limit, $sectionid, $tag);
        $engines = [];
        $names = [];
        $cards = [];
        foreach ($result->cards as $card) {
            $cardcourse = (int)$card->courseid;
            $config = $configs[$cardcourse];
            $engines[$cardcourse] ??= new fsrs_engine((float)$config->targetretention);
            $names[$cardcourse] ??= self::plain_text(
                get_course($cardcourse)->fullname,
                context_course::instance($cardcourse)
            );
            $exported = self::export_card($card, $engines[$cardcourse], (int)$config->examdate, $now);
            $cards[] = ['coursename' => $names[$cardcourse]] + $exported;
        }
        return [
            'courseid' => $courseid,
            'frozen' => false,
            'duecount' => $result->duecount,
            'newcount' => $result->newcount,
            'cards' => $cards,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'Course asked for, or 0 for every course'),
            'frozen' => new external_value(PARAM_BOOL, 'Whether the course deck is paused for an exam'),
            'duecount' => new external_value(PARAM_INT, 'Cards due now, including those not returned'),
            'newcount' => new external_value(PARAM_INT, 'New cards still allowed today, including those not returned'),
            'cards' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Card id'),
                'courseid' => new external_value(PARAM_INT, 'Course of the card'),
                'coursename' => new external_value(PARAM_RAW, 'Course name, plain text'),
                'sectionid' => new external_value(PARAM_INT, 'Linked course section, or 0'),
                'source' => new external_value(PARAM_ALPHAEXT, 'curated, quiz_auto or student'),
                'fronthtml' => new external_value(PARAM_RAW, 'Prompt side, formatted'),
                'fronthtmlformat' => new external_format_value('fronthtml'),
                'backhtml' => new external_value(PARAM_RAW, 'Answer side, formatted'),
                'backhtmlformat' => new external_format_value('backhtml'),
                'tags' => new external_multiple_structure(new external_value(PARAM_RAW, 'Tag, plain text')),
                'isnew' => new external_value(PARAM_BOOL, 'Whether the learner meets the card for the first time'),
                'state' => new external_value(PARAM_ALPHA, 'new, learning, review or relearning'),
                'nextdue' => new external_value(PARAM_INT, 'When the card became due, or 0 for a new card'),
                'reps' => new external_value(PARAM_INT, 'Ratings given so far'),
                'lapses' => new external_value(PARAM_INT, 'Times forgotten after being learned'),
                'retrievability' => new external_value(PARAM_FLOAT, 'Estimated chance of recall now, 0 to 1'),
                'intervals' => new external_multiple_structure(new external_single_structure([
                    'rating' => new external_value(PARAM_INT, 'Rating: 1 Again, 2 Hard, 3 Good, 4 Easy'),
                    'seconds' => new external_value(PARAM_INT, 'Time until the card comes back after this rating'),
                ]), 'Outcome of each rating, for the labels of the rating buttons'),
            ])),
        ]);
    }

    /**
     * Decks of every course the user studies on the Dashboard: with a block, the capability and no pause.
     *
     * @param int $now Current time.
     * @return array<int, stdClass> Resolved settings keyed by course id.
     */
    private static function dashboard_decks(int $now): array {
        $configs = [];
        foreach (enrol_get_my_courses(['id']) as $course) {
            $context = context_course::instance((int)$course->id);
            if (!has_capability('block/spacedeck:study', $context)) {
                continue;
            }
            $config = deck::course_config((int)$course->id);
            if ($config !== null && !deck::is_frozen($config, $now)) {
                $configs[(int)$course->id] = $config;
            }
        }
        return $configs;
    }

    /**
     * One card as returned to the player, without the course name.
     *
     * @param stdClass $card Card record with its memory state or null.
     * @param fsrs_engine $engine Engine with the course target retention.
     * @param int $examdate Exam date of the course, or 0.
     * @param int $now Current time.
     * @return array
     */
    private static function export_card(stdClass $card, fsrs_engine $engine, int $examdate, int $now): array {
        $context = context_course::instance((int)$card->courseid);
        [$front, $frontformat] = util::format_text(
            $card->fronthtml,
            (int)$card->fronthtmlformat,
            $context,
            'block_spacedeck',
            card_files::AREA_FRONT,
            (int)$card->id
        );
        [$back, $backformat] = util::format_text(
            $card->backhtml,
            (int)$card->backhtmlformat,
            $context,
            'block_spacedeck',
            card_files::AREA_BACK,
            (int)$card->id
        );
        $memory = $card->memory;
        $intervals = [];
        foreach ($engine->preview($memory, $now, $examdate) as $rating => $outcome) {
            $intervals[] = ['rating' => $rating, 'seconds' => max(0, (int)$outcome->nextdue - $now)];
        }
        $tags = deck::split_tags((string)$card->tags);
        return [
            'id' => (int)$card->id,
            'courseid' => (int)$card->courseid,
            'sectionid' => (int)$card->sectionid,
            'source' => (string)$card->source,
            'fronthtml' => $front,
            'fronthtmlformat' => $frontformat,
            'backhtml' => $back,
            'backhtmlformat' => $backformat,
            'tags' => array_map(
                fn(string $tag): string => self::plain_text($tag, $context),
                $tags
            ),
            'isnew' => $memory === null,
            'state' => $memory === null ? fsrs_engine::STATE_NEW : $memory->state,
            'nextdue' => $memory === null ? 0 : $memory->nextdue,
            'reps' => $memory === null ? 0 : $memory->reps,
            'lapses' => $memory === null ? 0 : $memory->lapses,
            'retrievability' => $memory === null ? 0.0 : round($engine->current_retrievability($memory, $now), 4),
            'intervals' => $intervals,
        ];
    }

    /**
     * A name or a tag as plain text, for pages that show it as text.
     *
     * @param string $text Text as stored.
     * @param context_course $context Course of the text.
     * @return string
     */
    public static function plain_text(string $text, context_course $context): string {
        global $CFG;
        $text = util::format_string($text, $context, true, ['escape' => false]);
        // On sites that keep tags in names, format_string() gives HTML.
        return empty($CFG->formatstringstriptags) ? html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $text;
    }
}
