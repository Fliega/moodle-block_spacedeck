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

namespace block_spacedeck\ingestion;

use block_spacedeck\event\card_created;
use block_spacedeck\local\deck;
use block_spacedeck\scheduler\review_service;
use context;
use context_course;
use html_writer;
use mod_quiz\question\display_options;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use question_attempt;
use question_definition;
use question_display_options;
use question_engine;
use stdClass;

/**
 * Turns the questions a learner missed in a quiz into personal cards, and releases them once the quiz review allows.
 *
 * A question counts as missed when the learner scored less than the course mastery threshold of its marks. Each
 * learner has at most one card per question in a course: missing the question again refreshes the card and counts
 * as a lapse of what was learned. Cards stay pending until the quiz review settings show the learner both the
 * attempt and the right answer, so a deck can never reveal answers while a quiz is still open.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_extractor {
    /** @var float Tolerance when comparing a fraction with the threshold. */
    private const EPSILON = 0.0000001;

    /**
     * Create or refresh the cards for the missed questions of a finished attempt.
     *
     * Does nothing for previews, unfinished or ungraded attempts, and in courses whose deck does not use quiz cards.
     *
     * @param int $attemptid Quiz attempt.
     * @param int|null $now Current time, or null for now.
     * @return int Number of cards created or refreshed.
     */
    public static function process_attempt(int $attemptid, ?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        self::require_libraries();

        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid]);
        if (!$attempt || !empty($attempt->preview) || $attempt->state !== quiz_attempt::FINISHED) {
            return 0;
        }
        $courseid = (int)$DB->get_field('quiz', 'course', ['id' => $attempt->quiz]);
        $config = $courseid ? self::quiz_deck_config($courseid) : null;
        if ($config === null) {
            return 0;
        }

        $userid = (int)$attempt->userid;
        $settings = quiz_settings::create((int)$attempt->quiz, $userid);
        $released = self::is_released($settings->get_quiz(), $attempt);
        $cm = $settings->get_cm();
        $context = context_course::instance($courseid);
        $quba = question_engine::load_questions_usage_by_activity((int)$attempt->uniqueid);

        $count = 0;
        foreach ($quba->get_slots() as $slot) {
            $qa = $quba->get_question_attempt($slot);
            $fraction = $qa->get_fraction();
            if ($fraction === null || $qa->get_max_mark() <= 0) {
                continue;
            }
            $question = $qa->get_question(false);
            $source = (object)[
                'courseid' => $courseid,
                'userid' => $userid,
                'attemptid' => $attemptid,
                'cmid' => (int)$cm->id,
                'sectionid' => (int)$cm->section,
                'questionid' => (int)$question->id,
            ];
            if ((float)$fraction < (float)$config->masterythreshold - self::EPSILON) {
                $card = (object)[
                    'fronthtml' => self::build_front($qa, $question),
                    'fronthtmlformat' => (int)$question->questiontextformat,
                    'backhtml' => self::build_back($qa, $question, $context),
                    'backhtmlformat' => FORMAT_HTML,
                ];
                self::save_card($source, $card, $released, $config, $context, $now);
                $count++;
            } else {
                self::drop_unstudied_card($source);
            }
        }
        return $count;
    }

    /**
     * Whether the quiz review lets the learner see both the attempt and the right answer.
     *
     * The short "immediately after the attempt" review window is ignored: cards are released only by the settings
     * that apply later while the quiz is open, or after it closes.
     *
     * @param stdClass $quiz Quiz settings with the learner's overrides applied.
     * @param stdClass $attempt Row of quiz_attempts.
     * @return bool
     */
    public static function is_released(stdClass $quiz, stdClass $attempt): bool {
        self::require_libraries();
        if ($attempt->state !== quiz_attempt::FINISHED) {
            return false;
        }
        $when = quiz_attempt_state($quiz, $attempt);
        if ($when === display_options::IMMEDIATELY_AFTER) {
            $when = display_options::LATER_WHILE_OPEN;
        }
        $options = display_options::make_from_quiz($quiz, $when);
        return !empty($options->attempt) && (int)$options->rightanswer === question_display_options::VISIBLE;
    }

    /**
     * Activate pending quiz cards whose quiz review now shows the right answer.
     *
     * Quizzes whose review can never show both the attempt and the right answer are skipped without loading them.
     * Cards whose attempt was deleted are hidden, as they can no longer be checked.
     *
     * @return int Number of cards activated.
     */
    public static function release_pending_cards(): int {
        global $DB;
        self::require_libraries();

        $hidesql = "source = :source AND status = :pending AND attemptid IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM {quiz_attempts} qa WHERE qa.id = {block_spacedeck_cards}.attemptid)";
        $params = ['source' => deck::SOURCE_QUIZ, 'pending' => deck::STATUS_PENDING];
        $DB->set_field_select('block_spacedeck_cards', 'status', deck::STATUS_HIDDEN, $hidesql, $params);

        $later = display_options::LATER_WHILE_OPEN | display_options::AFTER_CLOSE;
        $bits = $DB->sql_bitand($DB->sql_bitand('q.reviewattempt', 'q.reviewrightanswer'), $later);
        $sql = "SELECT DISTINCT qa.id, qa.quiz, qa.userid, qa.state, qa.timefinish
                  FROM {block_spacedeck_cards} c
                  JOIN {quiz_attempts} qa ON qa.id = c.attemptid
                  JOIN {quiz} q ON q.id = qa.quiz
                 WHERE c.source = :source
                   AND c.status = :pending
                   AND qa.state = :finished
                   AND $bits <> 0";
        $attempts = $DB->get_records_sql($sql, $params + ['finished' => quiz_attempt::FINISHED]);

        $quizzes = [];
        $released = 0;
        foreach ($attempts as $attempt) {
            $key = $attempt->quiz . '-' . $attempt->userid;
            if (!isset($quizzes[$key])) {
                $quizzes[$key] = quiz_settings::create((int)$attempt->quiz, (int)$attempt->userid)->get_quiz();
            }
            if (!self::is_released($quizzes[$key], $attempt)) {
                continue;
            }
            $select = 'attemptid = :attemptid AND source = :source AND status = :pending';
            $where = ['attemptid' => (int)$attempt->id] + $params;
            $released += $DB->count_records_select('block_spacedeck_cards', $select, $where);
            $DB->set_field_select('block_spacedeck_cards', 'status', deck::STATUS_ACTIVE, $select, $where);
        }
        return $released;
    }

    /**
     * Deck settings of a course when its deck takes cards from quizzes, otherwise null.
     *
     * @param int $courseid Course.
     * @return stdClass|null
     */
    private static function quiz_deck_config(int $courseid): ?stdClass {
        if (!get_config('block_spacedeck', 'enabled')) {
            return null;
        }
        $config = deck::course_config($courseid);
        if ($config === null || !in_array(deck::SOURCE_QUIZ, deck::sources_for_mode($config->deckmode), true)) {
            return null;
        }
        return $config;
    }

    /**
     * Insert a new quiz card or refresh the learner's existing card for the same question.
     *
     * @param stdClass $source Course, learner, attempt, module, section and question of the card.
     * @param stdClass $card Front and back text with their formats.
     * @param bool $released Whether the quiz review already shows the right answer.
     * @param stdClass $config Resolved deck settings.
     * @param context $context Course context.
     * @param int $now Current time.
     * @return void
     */
    private static function save_card(
        stdClass $source,
        stdClass $card,
        bool $released,
        stdClass $config,
        context $context,
        int $now
    ): void {
        global $DB;
        $existing = $DB->get_record('block_spacedeck_cards', [
            'courseid' => $source->courseid,
            'source' => deck::SOURCE_QUIZ,
            'ownerid' => $source->userid,
            'questionid' => $source->questionid,
        ], '*', IGNORE_MULTIPLE);

        if (!$existing) {
            $card->courseid = $source->courseid;
            $card->sectionid = $source->sectionid;
            $card->source = deck::SOURCE_QUIZ;
            $card->ownerid = $source->userid;
            $card->questionid = $source->questionid;
            $card->cmid = $source->cmid;
            $card->attemptid = $source->attemptid;
            $card->creatorid = 0;
            $card->status = $released ? deck::STATUS_ACTIVE : deck::STATUS_PENDING;
            $card->votes = 0;
            $card->timecreated = $now;
            $card->timemodified = $now;
            $card->id = $DB->insert_record('block_spacedeck_cards', $card);
            card_created::create([
                'context' => $context,
                'objectid' => $card->id,
                'userid' => 0,
                'relateduserid' => $source->userid,
                'other' => ['source' => deck::SOURCE_QUIZ, 'questionid' => $source->questionid, 'automatic' => true],
            ])->trigger();
            return;
        }

        $newerattempt = $source->attemptid > (int)$existing->attemptid;
        $update = (object)['id' => (int)$existing->id];
        if ($newerattempt || $source->attemptid === (int)$existing->attemptid) {
            $update->cmid = $source->cmid;
            $update->sectionid = $source->sectionid;
            $update->attemptid = $source->attemptid;
            $update->fronthtml = $card->fronthtml;
            $update->fronthtmlformat = $card->fronthtmlformat;
            $update->backhtml = $card->backhtml;
            $update->backhtmlformat = $card->backhtmlformat;
        }
        if ($released && $existing->status === deck::STATUS_PENDING) {
            $update->status = deck::STATUS_ACTIVE;
        }
        $update->timemodified = $now;
        $DB->update_record('block_spacedeck_cards', $update);

        if ($newerattempt) {
            review_service::apply_lapse((int)$existing->id, $source->userid, $now, $config);
        }
    }

    /**
     * Remove a card a regrade no longer justifies, as long as the learner never saw it.
     *
     * @param stdClass $source Course, learner, attempt and question.
     * @return void
     */
    private static function drop_unstudied_card(stdClass $source): void {
        global $DB;
        $sql = "SELECT c.id
                  FROM {block_spacedeck_cards} c
             LEFT JOIN {block_spacedeck_state} s ON s.cardid = c.id
                 WHERE c.courseid = :courseid
                   AND c.source = :source
                   AND c.ownerid = :ownerid
                   AND c.questionid = :questionid
                   AND c.attemptid = :attemptid
                   AND c.status = :pending
                   AND s.id IS NULL";
        $cardids = $DB->get_fieldset_sql($sql, [
            'courseid' => $source->courseid,
            'source' => deck::SOURCE_QUIZ,
            'ownerid' => $source->userid,
            'questionid' => $source->questionid,
            'attemptid' => $source->attemptid,
            'pending' => deck::STATUS_PENDING,
        ]);
        if ($cardids) {
            [$insql, $params] = $DB->get_in_or_equal($cardids, SQL_PARAMS_NAMED, 'card');
            deck::delete_cards_where("id $insql", $params);
        }
    }

    /**
     * Prompt side: the question text, with its files served through the quiz attempt.
     *
     * @param question_attempt $qa Question attempt.
     * @param question_definition $question Question as attempted.
     * @return string
     */
    private static function build_front(question_attempt $qa, question_definition $question): string {
        return $qa->rewrite_pluginfile_urls((string)$question->questiontext, 'question', 'questiontext', $question->id);
    }

    /**
     * Answer side: the right answer and the general feedback of the question.
     *
     * @param question_attempt $qa Question attempt.
     * @param question_definition $question Question as attempted.
     * @param context $context Course context.
     * @return string HTML.
     */
    private static function build_back(question_attempt $qa, question_definition $question, context $context): string {
        $parts = [];
        $rightanswer = $qa->get_right_answer_summary();
        if ($rightanswer !== null && trim((string)$rightanswer) !== '') {
            $parts[] = html_writer::tag('p', s($rightanswer), ['class' => 'block-spacedeck-rightanswer']);
        }
        $feedback = (string)($question->generalfeedback ?? '');
        if (!html_is_blank($feedback)) {
            $feedback = $qa->rewrite_pluginfile_urls($feedback, 'question', 'generalfeedback', $question->id);
            $parts[] = html_writer::div(format_text($feedback, (int)$question->generalfeedbackformat, [
                'context' => $context,
                'filter' => false,
                'noclean' => true,
                'para' => false,
            ]), 'block-spacedeck-feedback');
        }
        if (!$parts) {
            $parts[] = html_writer::tag('p', get_string('quizcard_noanswer', 'block_spacedeck'));
        }
        return implode("\n", $parts);
    }

    /**
     * Load the quiz and question engine libraries.
     *
     * @return void
     */
    private static function require_libraries(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/questionlib.php');
    }
}
