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
 * learner has at most one card per question in the deck: missing the question again refreshes the card and counts
 * as a lapse of what was learned. Cards stay pending until the quiz review settings show the learner both the
 * attempt and the right answer, so a deck can never reveal answers while a quiz is still open. When the learner
 * already studies a card of the question, a miss under a closed review waits in a second, pending card, and the card
 * in the deck changes only once that review opens.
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
        $options = self::review_options($settings->get_quiz(), $attempt);
        $withfeedback = (int)$options->generalfeedback === question_display_options::VISIBLE;
        $cm = $settings->get_cm();
        $context = context_course::instance($courseid);
        $quba = question_engine::load_questions_usage_by_activity((int)$attempt->uniqueid);

        $count = 0;
        foreach ($quba->get_slots() as $slot) {
            $qa = $quba->get_question_attempt($slot);
            $fraction = $qa->get_fraction();
            if ($fraction === null && $qa->get_state()->is_gave_up()) {
                // The quiz counts a question left blank as zero marks.
                $fraction = 0.0;
            }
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
                    'backhtml' => self::build_back($qa, $question, $context, $withfeedback),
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
        $options = self::review_options($quiz, $attempt);
        return !empty($options->attempt) && (int)$options->rightanswer === question_display_options::VISIBLE;
    }

    /**
     * What the quiz review shows the learner now, leaving out the short window right after the attempt.
     *
     * @param stdClass $quiz Quiz settings with the learner's overrides applied.
     * @param stdClass $attempt Row of quiz_attempts, finished.
     * @return display_options
     */
    private static function review_options(stdClass $quiz, stdClass $attempt): display_options {
        $when = quiz_attempt_state($quiz, $attempt);
        if ($when === display_options::IMMEDIATELY_AFTER) {
            $when = display_options::LATER_WHILE_OPEN;
        }
        return display_options::make_from_quiz($quiz, $when);
    }

    /**
     * Bring pending quiz cards into the deck once their quiz review shows the right answer.
     *
     * The attempt is read again, so the cards follow the review settings and the grades of this moment. Cards wait
     * while the course deck does not take cards from quizzes.
     *
     * Quizzes whose review can never show both the attempt and the right answer are skipped without loading them.
     * Cards whose attempt was deleted are hidden, as they can no longer be checked.
     *
     * @return int Number of cards released.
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
        $sql = "SELECT DISTINCT qa.id, qa.quiz, qa.userid, qa.state, qa.timefinish, q.course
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
            if (self::quiz_deck_config((int)$attempt->course) === null) {
                continue;
            }
            $key = $attempt->quiz . '-' . $attempt->userid;
            if (!isset($quizzes[$key])) {
                $quizzes[$key] = quiz_settings::create((int)$attempt->quiz, (int)$attempt->userid)->get_quiz();
            }
            if (!self::is_released($quizzes[$key], $attempt)) {
                continue;
            }
            $select = 'attemptid = :attemptid AND source = :source AND status = :pending';
            $where = ['attemptid' => (int)$attempt->id] + $params;
            $waiting = $DB->count_records_select('block_spacedeck_cards', $select, $where);
            try {
                self::process_attempt((int)$attempt->id);
            } catch (\Throwable $e) {
                // One attempt that cannot be read must not hold back the cards of everybody else.
                mtrace_exception($e);
                continue;
            }
            $left = $DB->count_records_select('block_spacedeck_cards', $select, $where);
            $released += $waiting - $left;
            if ($left && self::is_released($quizzes[$key], $attempt)) {
                // The attempt no longer has these questions, for example after a regrade with a newer version.
                deck::delete_cards_where($select, $where);
            }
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
     * While the review of the attempt is closed, only a pending card is written.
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
        $records = $DB->get_records('block_spacedeck_cards', [
            'courseid' => $source->courseid,
            'source' => deck::SOURCE_QUIZ,
            'ownerid' => $source->userid,
            'questionid' => $source->questionid,
        ], 'id ASC');
        $held = null;
        $shown = null;
        foreach ($records as $record) {
            if ($record->status === deck::STATUS_PENDING) {
                $held = $held ?? $record;
            } else if ($shown === null || ($shown->status !== deck::STATUS_ACTIVE && $record->status === deck::STATUS_ACTIVE)) {
                $shown = $record;
            }
        }
        $isnewerheld = $held !== null && (int)$held->attemptid > $source->attemptid;

        if (!$released) {
            // The learner must not notice this attempt yet, so a card in the deck stays exactly as it is.
            if ($isnewerheld || ($shown !== null && $source->attemptid <= (int)$shown->attemptid)) {
                return;
            }
            if ($held !== null) {
                self::update_card($held, $source, $card, deck::STATUS_PENDING, $now);
            } else {
                self::insert_card($source, $card, deck::STATUS_PENDING, $context, $now);
            }
            return;
        }

        if ($shown !== null && $held !== null && !$isnewerheld) {
            deck::delete_cards_where('id = :id', ['id' => (int)$held->id]);
        }
        $target = $shown ?? ($isnewerheld ? null : $held);
        if ($target === null) {
            self::insert_card($source, $card, deck::STATUS_ACTIVE, $context, $now);
            return;
        }
        if ($source->attemptid < (int)$target->attemptid) {
            return;
        }
        $status = $target->status === deck::STATUS_PENDING ? deck::STATUS_ACTIVE : (string)$target->status;
        self::update_card($target, $source, $card, $status, $now);
        if ($source->attemptid > (int)$target->attemptid) {
            review_service::apply_lapse((int)$target->id, $source->userid, $now, $config);
        }
    }

    /**
     * Insert a quiz card.
     *
     * @param stdClass $source Course, learner, attempt, module, section and question of the card.
     * @param stdClass $card Front and back text with their formats.
     * @param string $status Status of the new card.
     * @param context $context Course context.
     * @param int $now Current time.
     * @return void
     */
    private static function insert_card(stdClass $source, stdClass $card, string $status, context $context, int $now): void {
        global $DB;
        $record = clone $card;
        $record->courseid = $source->courseid;
        $record->sectionid = $source->sectionid;
        $record->source = deck::SOURCE_QUIZ;
        $record->ownerid = $source->userid;
        $record->questionid = $source->questionid;
        $record->cmid = $source->cmid;
        $record->attemptid = $source->attemptid;
        $record->creatorid = 0;
        $record->status = $status;
        $record->votes = 0;
        $record->timecreated = $now;
        $record->timemodified = $now;
        $record->id = $DB->insert_record('block_spacedeck_cards', $record);
        card_created::create([
            'context' => $context,
            'objectid' => $record->id,
            'userid' => 0,
            'relateduserid' => $source->userid,
            'other' => ['source' => deck::SOURCE_QUIZ, 'questionid' => $source->questionid, 'automatic' => true],
        ])->trigger();
    }

    /**
     * Give a quiz card the content of another attempt.
     *
     * @param stdClass $existing Card record.
     * @param stdClass $source Course, learner, attempt, module, section and question of the card.
     * @param stdClass $card Front and back text with their formats.
     * @param string $status Status of the card from now on.
     * @param int $now Current time.
     * @return void
     */
    private static function update_card(
        stdClass $existing,
        stdClass $source,
        stdClass $card,
        string $status,
        int $now
    ): void {
        global $DB;
        $update = clone $card;
        $update->id = (int)$existing->id;
        $update->cmid = $source->cmid;
        $update->sectionid = $source->sectionid;
        $update->attemptid = $source->attemptid;
        $update->status = $status;
        $update->timemodified = $now;
        $DB->update_record('block_spacedeck_cards', $update);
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
     * Answer side: the right answer and, when the review shows it, the general feedback of the question.
     *
     * @param question_attempt $qa Question attempt.
     * @param question_definition $question Question as attempted.
     * @param context $context Course context.
     * @param bool $withfeedback Whether the quiz review shows the general feedback.
     * @return string HTML.
     */
    private static function build_back(
        question_attempt $qa,
        question_definition $question,
        context $context,
        bool $withfeedback
    ): string {
        $parts = [];
        $rightanswer = $qa->get_right_answer_summary();
        if ($rightanswer !== null && trim((string)$rightanswer) !== '') {
            $parts[] = html_writer::tag('p', s($rightanswer), ['class' => 'block-spacedeck-rightanswer']);
        }
        $feedback = (string)($question->generalfeedback ?? '');
        if ($withfeedback && !html_is_blank($feedback)) {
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
