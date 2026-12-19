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
use core_tag_tag;
use html_writer;
use moodle_exception;
use question_bank;
use question_definition;
use question_engine;
use stdClass;
use Throwable;

/**
 * Turns the questions of a question bank category into shared cards of a course deck.
 *
 * Only the latest ready version of each question is used, and a question already in the deck is skipped, so running
 * the import again after adding questions brings in just the new ones. The prompt side is the question text, with the
 * choices of multiple choice questions and blanks for the gaps of gap questions; the answer side is the right answer
 * and the general feedback. Pictures of the question text and feedback are copied to the card.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_bank_import {
    /** @var string[] Question types without a right answer a card can show. */
    public const SKIPPED_TYPES = ['ddimageortext', 'ddmarker', 'description', 'essay', 'random'];

    /** @var string[] Capabilities that let a teacher use the questions of a category. */
    private const CAPABILITIES = ['moodle/question:useall', 'moodle/question:viewall'];

    /** @var context_course Course context. */
    private context_course $context;

    /**
     * Import into one course.
     *
     * @param int $courseid Course.
     */
    public function __construct(int $courseid) {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $this->context = context_course::instance($courseid);
    }

    /**
     * Question categories the current user can turn into cards, with the number of questions in each.
     *
     * These are the categories of the course, of its question banks and quizzes, and of the course category and site
     * banks above it, where the user may use or view all questions.
     *
     * @return stdClass[] Categories in bank order, each with id, name (with its parents), contextid, bank and count;
     *     names are plain text, to be escaped on output.
     */
    public function categories(): array {
        global $DB;
        $contexts = $this->bank_contexts();
        if (!$contexts) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($contexts), SQL_PARAMS_NAMED);
        $records = $DB->get_records_select(
            'question_categories',
            "contextid $insql",
            $params,
            'contextid, parent, sortorder, name',
            'id, name, contextid, parent'
        );
        $counts = $this->question_counts(array_keys($records));

        $categories = [];
        foreach ($records as $record) {
            if ((int)$record->parent === 0) {
                continue;
            }
            $categories[] = (object)[
                'id' => (int)$record->id,
                'name' => $this->full_name($record, $records),
                'contextid' => (int)$record->contextid,
                'bank' => $contexts[(int)$record->contextid],
                'count' => $counts[(int)$record->id] ?? 0,
            ];
        }
        return $categories;
    }

    /**
     * Cards for the questions of a category that are not in the deck yet, ready for card_importer::check().
     *
     * @param int $categoryid Question category.
     * @param bool $subcategories Whether to include the questions of its subcategories.
     * @param string $tags Tags added to every card, besides the question's own tags.
     * @param int $max Most cards to make.
     * @return array{0: array<int, array>, 1: int, 2: int} Cards keyed by question number counting from 1, the number of
     *     questions already in the deck, and the number left over beyond the most cards.
     * @throws moodle_exception When the user may not use the category.
     */
    public function convert(int $categoryid, bool $subcategories, string $tags, int $max): array {
        $category = $this->require_category($categoryid);
        $categoryids = $subcategories ? array_map('intval', (array)question_categorylist($categoryid)) : [$categoryid];
        $questions = $this->latest_questions($categoryids);
        $existing = $this->entries_in_deck();

        $new = array_filter($questions, fn(stdClass $q): bool => !isset($existing[(int)$q->entryid]));
        $already = count($questions) - count($new);
        $left = max(0, count($new) - $max);
        $new = array_slice($new, 0, $max);

        $cards = [];
        $number = 0;
        foreach ($new as $record) {
            $cards[++$number] = $this->question_card($record, (int)$category->contextid, $tags);
        }
        return [$cards, $already, $left];
    }

    /**
     * Card for one question.
     *
     * @param stdClass $record Question id, name and type.
     * @param int $contextid Context of the question bank.
     * @param string $tags Tags added to every card.
     * @return array
     */
    private function question_card(stdClass $record, int $contextid, string $tags): array {
        $label = format_string($record->name, true, ['context' => $this->context]);
        if (in_array($record->qtype, self::SKIPPED_TYPES, true)) {
            return ['error' => get_string('error_questiontype', 'block_spacedeck', ['name' => $label, 'type' => $record->qtype])];
        }
        try {
            $question = question_bank::load_question((int)$record->id, false);
            $answer = $this->right_answer($question);
        } catch (Throwable $e) {
            debugging('Question ' . $record->id . ' could not be loaded: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $answer = '';
        }
        if ($answer === '') {
            return ['error' => get_string('error_questionnoanswer', 'block_spacedeck', $label)];
        }

        $back = html_writer::tag('p', s($answer), ['class' => 'block-spacedeck-rightanswer']);
        $feedback = question_xml::format_html((string)$question->generalfeedback, (int)$question->generalfeedbackformat);
        if (!html_is_blank($feedback)) {
            $back .= "\n" . html_writer::div($feedback, 'block-spacedeck-feedback');
        }
        $questiontags = core_tag_tag::get_item_tags_array('core_question', 'question', (int)$record->id);
        $source = ['contextid' => $contextid, 'component' => 'question', 'itemid' => (int)$record->id];
        return [
            'fronthtml' => $this->front($question),
            'backhtml' => $back,
            'tags' => implode(',', array_merge([$tags], str_replace(',', ' ', $questiontags))) . ',',
            'sectionid' => 0,
            'questionid' => (int)$record->id,
            'files' => [
                card_files::AREA_FRONT => ['copy' => $source + ['filearea' => 'questiontext']],
                card_files::AREA_BACK => ['copy' => $source + ['filearea' => 'generalfeedback']],
            ],
        ];
    }

    /**
     * Prompt side: the question text, with blanks for gaps and the choices of multiple choice questions.
     *
     * @param question_definition $question Question.
     * @return string HTML.
     */
    private function front(question_definition $question): string {
        $text = question_xml::format_html((string)$question->questiontext, (int)$question->questiontextformat);
        $text = preg_replace('/\[\[\d+\]\]|\{#\d+\}/', question_xml::BLANK, $text);
        if ($question->get_type_name() !== 'multichoice' || empty($question->answers)) {
            return $text;
        }
        $choices = '';
        foreach ($question->answers as $answer) {
            $choice = trim(html_to_text(format_text((string)$answer->answer, (int)$answer->answerformat, [
                'context' => $this->context,
                'filter' => false,
                'para' => false,
            ]), 0, false));
            if ($choice !== '') {
                $choices .= html_writer::tag('li', s($choice));
            }
        }
        return $choices === '' ? $text : $text . "\n" . html_writer::tag('ul', $choices, ['class' => 'block-spacedeck-choices']);
    }

    /**
     * Right answer of a question, as the quiz review shows it.
     *
     * The question is started in a usage that is never saved, so nothing is written to the database.
     *
     * @param question_definition $question Question.
     * @return string Plain text, empty when the question type has no right answer to show.
     */
    private function right_answer(question_definition $question): string {
        $quba = question_engine::make_questions_usage_by_activity('block_spacedeck', $this->context);
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($question, 1);
        $quba->start_question($slot);
        return trim((string)$quba->get_right_answer_summary($slot));
    }

    /**
     * Load a category the user may turn into cards.
     *
     * @param int $categoryid Question category.
     * @return stdClass
     * @throws moodle_exception When the category does not exist, is not in reach of the course or the user lacks access.
     */
    private function require_category(int $categoryid): stdClass {
        global $DB;
        $category = $DB->get_record('question_categories', ['id' => $categoryid]);
        if (!$category || (int)$category->parent === 0 || !isset($this->bank_contexts()[(int)$category->contextid])) {
            throw new moodle_exception('error_nocategory', 'block_spacedeck');
        }
        return $category;
    }

    /**
     * Contexts whose question banks the user can use, with the bank name.
     *
     * @return array<int, string> Bank names keyed by context id.
     */
    private function bank_contexts(): array {
        global $DB;
        $contextids = $this->context->get_parent_context_ids(true);
        $modules = $DB->get_fieldset_select(
            'context',
            'id',
            'contextlevel = :level AND ' . $DB->sql_like('path', ':path'),
            ['level' => CONTEXT_MODULE, 'path' => $this->context->path . '/%']
        );
        $banks = [];
        foreach (array_merge($contextids, $modules) as $contextid) {
            $context = context::instance_by_id((int)$contextid, IGNORE_MISSING);
            if ($context && has_any_capability(self::CAPABILITIES, $context)) {
                $name = $context->get_context_name(true, true);
                $banks[(int)$context->id] = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $banks;
    }

    /**
     * Number of ready questions in each category.
     *
     * @param int[] $categoryids Categories.
     * @return array<int, int> Counts keyed by category id.
     */
    private function question_counts(array $categoryids): array {
        $counts = [];
        foreach ($this->latest_questions($categoryids) as $question) {
            $counts[(int)$question->categoryid] = ($counts[(int)$question->categoryid] ?? 0) + 1;
        }
        return $counts;
    }

    /**
     * The latest version of each question in some categories, when that version is ready.
     *
     * @param int[] $categoryids Categories.
     * @return stdClass[] Question id, name, type, bank entry and category, in bank order.
     */
    private function latest_questions(array $categoryids): array {
        global $DB;
        if (!$categoryids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED);
        $sql = "SELECT q.id, q.name, q.qtype, qbe.id AS entryid, qbe.questioncategoryid AS categoryid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                 WHERE qbe.questioncategoryid $insql
                   AND q.parent = 0
                   AND qv.status = :ready
                   AND qv.version = (SELECT MAX(v.version)
                                       FROM {question_versions} v
                                      WHERE v.questionbankentryid = qbe.id)
              ORDER BY qbe.questioncategoryid, qbe.id";
        return array_values($DB->get_records_sql($sql, $params + ['ready' => 'ready']));
    }

    /**
     * Question bank entries that already have a shared card in the deck, in any version.
     *
     * @return array<int, true> Keyed by entry id.
     */
    private function entries_in_deck(): array {
        global $DB;
        $sql = "SELECT DISTINCT qv.questionbankentryid
                  FROM {block_spacedeck_cards} c
                  JOIN {question_versions} qv ON qv.questionid = c.questionid
                 WHERE c.courseid = :courseid
                   AND c.ownerid IS NULL
                   AND c.source = :curated";
        $ids = $DB->get_fieldset_sql($sql, ['courseid' => $this->context->instanceid, 'curated' => deck::SOURCE_CURATED]);
        return array_fill_keys(array_map('intval', $ids), true);
    }

    /**
     * Name of a category after the names of its parents, without the hidden top category.
     *
     * @param stdClass $category Category.
     * @param stdClass[] $all Categories keyed by id.
     * @return string
     */
    private function full_name(stdClass $category, array $all): string {
        $names = [];
        $seen = [];
        while ($category && (int)$category->parent !== 0 && !isset($seen[(int)$category->id])) {
            $seen[(int)$category->id] = true;
            array_unshift($names, format_string($category->name, true, ['context' => $this->context, 'escape' => false]));
            $category = $all[(int)$category->parent] ?? null;
        }
        return implode(' / ', $names);
    }
}
