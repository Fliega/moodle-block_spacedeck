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

use context_system;
use DOMDocument;
use DOMElement;
use html_writer;
use moodle_exception;

/**
 * Reads a Moodle XML question file and turns each question into a card.
 *
 * The prompt side is the question text, with the choices for multiple choice and the gaps left blank for gap fill,
 * drag and drop into text and embedded answer (Cloze) questions. The answer side holds the right answer and the general
 * feedback. Pictures embedded in the file come along. Question types without one right answer to show, such as essay
 * and description, are reported and skipped.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_xml {
    /** @var string What stands for a gap on the prompt side. */
    public const BLANK = '_____';

    /** @var string[] Question types this reader turns into cards. */
    public const TYPES = ['ddwtos', 'gapselect', 'match', 'multianswer', 'multichoice', 'numerical', 'shortanswer', 'truefalse'];

    /** @var string Embedded answer (Cloze) sub-question: number, type and answers. */
    private const CLOZE_PATTERN = '/\{\d*:[A-Z_]+:((?:\\\\.|[^\\\\}])*)\}/u';

    /**
     * Cards from a Moodle XML file.
     *
     * @param string $content File content.
     * @return array<int, array> Cards keyed by question number, counting from 1, in the form card_importer::check()
     *     takes: fronthtml, backhtml, tags, sectionid and files, or error when the question cannot become a card.
     * @throws moodle_exception When the file is not a Moodle XML question file.
     */
    public function parse(string $content): array {
        $root = self::load($content);
        $cards = [];
        $number = 0;
        foreach ($root->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->tagName !== 'question' || $node->getAttribute('type') === 'category') {
                continue;
            }
            $number++;
            $cards[$number] = $this->question_card($node);
        }
        return $cards;
    }

    /**
     * Root element of a Moodle XML file.
     *
     * @param string $content File content.
     * @return DOMElement
     * @throws moodle_exception When the file is not well formed, declares a document type or is not a question file.
     */
    private static function load(string $content): DOMElement {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $content)) {
            throw new moodle_exception('error_xmlinvalid', 'block_spacedeck');
        }
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($content, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$dom->documentElement || $dom->documentElement->tagName !== 'quiz') {
            throw new moodle_exception('error_xmlinvalid', 'block_spacedeck');
        }
        return $dom->documentElement;
    }

    /**
     * Card for one question element.
     *
     * @param DOMElement $question Question element.
     * @return array
     */
    private function question_card(DOMElement $question): array {
        $type = $question->getAttribute('type');
        $name = trim(self::child_text($question, 'name'));
        $label = $name !== '' ? $name : $type;
        if (!in_array($type, self::TYPES, true)) {
            return ['error' => get_string('error_questiontype', 'block_spacedeck', ['name' => $label, 'type' => $type])];
        }

        $frontfiles = [];
        $text = self::rich_text($question, 'questiontext', $frontfiles);
        $backfiles = [];
        $feedback = self::rich_text($question, 'generalfeedback', $backfiles);

        [$front, $answer] = match ($type) {
            'ddwtos' => self::gap_sides($text, self::options($question, 'dragbox')),
            'gapselect' => self::gap_sides($text, self::options($question, 'selectoption')),
            'match' => self::match_sides($question, $text, $frontfiles, $backfiles),
            'multianswer' => self::cloze_sides($text),
            'multichoice' => self::choice_sides($question, $text, $frontfiles, $backfiles),
            default => [$text, self::typed_answer($question, $type)],
        };
        if ($answer === '') {
            return ['error' => get_string('error_questionnoanswer', 'block_spacedeck', $label)];
        }

        $back = $answer;
        if (!html_is_blank($feedback)) {
            $back .= "\n" . html_writer::div($feedback, 'block-spacedeck-feedback');
        }
        $frontfiles = array_intersect_key($frontfiles, self::used_files($front));
        $backfiles = array_intersect_key($backfiles + $frontfiles, self::used_files($back));
        return [
            'fronthtml' => $front,
            'backhtml' => $back,
            'tags' => implode(',', self::tags($question)) . ',',
            'sectionid' => 0,
            'files' => [card_files::AREA_FRONT => $frontfiles, card_files::AREA_BACK => $backfiles],
        ];
    }

    /**
     * Answer of a true or false, short answer or numerical question.
     *
     * @param DOMElement $question Question element.
     * @param string $type Question type.
     * @return string HTML, empty when there is no right answer.
     */
    private static function typed_answer(DOMElement $question, string $type): string {
        $best = self::best_answers($question);
        if (!$best) {
            return '';
        }
        if ($type === 'truefalse') {
            $value = \core_text::strtolower(self::child_text($best[0], 'text'));
            $text = get_string($value === 'false' ? 'false' : 'true', 'qtype_truefalse');
        } else if ($type === 'numerical') {
            $text = self::numerical_answer($question, $best[0]);
        } else {
            $text = implode(' / ', array_map(fn(DOMElement $answer): string => trim(self::child_text($answer, 'text')), $best));
        }
        return self::right_answer(s($text));
    }

    /**
     * Value of a numerical answer with its tolerance and main unit.
     *
     * @param DOMElement $question Question element.
     * @param DOMElement $answer Best answer.
     * @return string Plain text.
     */
    private static function numerical_answer(DOMElement $question, DOMElement $answer): string {
        $text = trim(self::child_text($answer, 'text'));
        $tolerance = trim(self::child_text($answer, 'tolerance'));
        if ($tolerance !== '' && is_numeric($tolerance) && (float)$tolerance > 0) {
            $text .= ' ± ' . $tolerance;
        }
        foreach (self::elements($question, 'units') as $units) {
            foreach (self::elements($units, 'unit') as $unit) {
                if ((float)self::child_text($unit, 'multiplier') === 1.0) {
                    return $text . ' ' . trim(self::child_text($unit, 'unit_name'));
                }
            }
        }
        return $text;
    }

    /**
     * Sides of a multiple choice question: the choices go under the prompt, the right ones on the back.
     *
     * @param DOMElement $question Question element.
     * @param string $text Question text.
     * @param array $frontfiles Files of the prompt side, extended with the files of the choices.
     * @param array $backfiles Files of the answer side, extended with the files of the right choices.
     * @return array{0: string, 1: string} Prompt and answer HTML.
     */
    private static function choice_sides(DOMElement $question, string $text, array &$frontfiles, array &$backfiles): array {
        $choices = [];
        $right = [];
        foreach (self::elements($question, 'answer') as $answer) {
            $files = [];
            $html = self::text_with_files($answer, $files);
            if (html_is_blank($html) && !$files) {
                continue;
            }
            $choices[] = html_writer::tag('li', $html);
            $frontfiles += $files;
            if ((float)$answer->getAttribute('fraction') > 0) {
                $right[] = html_writer::tag('li', $html);
                $backfiles += $files;
            }
        }
        if (!$choices || !$right) {
            return [$text, ''];
        }
        $front = $text . "\n" . html_writer::tag('ul', implode('', $choices), ['class' => 'block-spacedeck-choices']);
        $back = html_writer::tag('ul', implode('', $right), ['class' => 'block-spacedeck-rightanswer']);
        return [$front, $back];
    }

    /**
     * Sides of a matching question: the items under the prompt, the pairs on the back.
     *
     * @param DOMElement $question Question element.
     * @param string $text Question text.
     * @param array $frontfiles Files of the prompt side, extended with the files of the items.
     * @param array $backfiles Files of the answer side, extended with the files of the items.
     * @return array{0: string, 1: string} Prompt and answer HTML.
     */
    private static function match_sides(DOMElement $question, string $text, array &$frontfiles, array &$backfiles): array {
        $items = [];
        $pairs = [];
        foreach (self::elements($question, 'subquestion') as $sub) {
            $files = [];
            $item = self::text_with_files($sub, $files);
            $answer = trim(self::child_text(self::elements($sub, 'answer')[0] ?? $sub, 'text'));
            if (html_is_blank($item) && !$files) {
                continue;
            }
            $items[] = html_writer::tag('li', $item);
            $pairs[] = html_writer::tag('li', $item . ' → ' . html_writer::tag('strong', s($answer)));
            $frontfiles += $files;
            $backfiles += $files;
        }
        if (!$pairs) {
            return [$text, ''];
        }
        $front = $text . "\n" . html_writer::tag('ul', implode('', $items), ['class' => 'block-spacedeck-choices']);
        return [$front, html_writer::tag('ul', implode('', $pairs), ['class' => 'block-spacedeck-rightanswer'])];
    }

    /**
     * Sides of a gap fill or drag and drop into text question: [[n]] is the n-th choice.
     *
     * @param string $text Question text.
     * @param string[] $options Choice texts, counting from 1.
     * @return array{0: string, 1: string} Prompt and answer HTML.
     */
    public static function gap_sides(string $text, array $options): array {
        $complete = true;
        $filled = preg_replace_callback('/\[\[(\d+)\]\]/', function (array $match) use ($options, &$complete): string {
            if (!isset($options[(int)$match[1]])) {
                $complete = false;
                return self::BLANK;
            }
            return html_writer::tag('strong', s($options[(int)$match[1]]));
        }, $text, -1, $gaps);
        if (!$gaps || !$complete) {
            return [$text, ''];
        }
        $front = preg_replace('/\[\[\d+\]\]/', self::BLANK, $text);
        return [$front, html_writer::div($filled, 'block-spacedeck-rightanswer')];
    }

    /**
     * Sides of an embedded answer (Cloze) question: each sub-question shows its first fully right answer.
     *
     * @param string $text Question text with the sub-questions written in it.
     * @return array{0: string, 1: string} Prompt and answer HTML.
     */
    private static function cloze_sides(string $text): array {
        $complete = true;
        $filled = preg_replace_callback(self::CLOZE_PATTERN, function (array $match) use (&$complete): string {
            $answer = self::cloze_answer($match[1], str_contains($match[0], ':NUMERICAL:') || str_contains($match[0], ':NM:'));
            if ($answer === null) {
                $complete = false;
                return self::BLANK;
            }
            return html_writer::tag('strong', $answer);
        }, $text, -1, $gaps);
        if (!$gaps || !$complete) {
            return [$text, ''];
        }
        $front = preg_replace(self::CLOZE_PATTERN, self::BLANK, $text);
        return [$front, html_writer::div($filled, 'block-spacedeck-rightanswer')];
    }

    /**
     * First fully right answer of a Cloze sub-question.
     *
     * @param string $answers Answers of the sub-question, such as "=Paris#Right~London#Wrong".
     * @param bool $numerical Whether the sub-question is numerical, where "42:0.5" means 42 with a tolerance of 0.5.
     * @return string|null HTML, or null when no answer is fully right.
     */
    private static function cloze_answer(string $answers, bool $numerical): ?string {
        foreach (preg_split('/(?<!\\\\)~/', $answers) as $alternative) {
            if (!preg_match('/^(?:=|%100%)(.*)$/s', $alternative, $match)) {
                continue;
            }
            $answer = preg_split('/(?<!\\\\)#/', $match[1])[0];
            $answer = trim(preg_replace('/\\\\([~#}=%:\\\\])/', '$1', $answer));
            if ($numerical && preg_match('/^([^:]+):([0-9.eE+-]+)$/', $answer, $parts) && (float)$parts[2] > 0) {
                $answer = $parts[1] . ' ± ' . $parts[2];
            }
            return $answer;
        }
        return null;
    }

    /**
     * Answers with the highest positive grade.
     *
     * @param DOMElement $question Question element.
     * @return DOMElement[]
     */
    private static function best_answers(DOMElement $question): array {
        $best = [];
        $top = 0.0;
        foreach (self::elements($question, 'answer') as $answer) {
            $fraction = (float)$answer->getAttribute('fraction');
            if ($fraction <= 0 || trim(self::child_text($answer, 'text')) === '') {
                continue;
            }
            if ($fraction > $top) {
                $best = [];
                $top = $fraction;
            }
            if ($fraction === $top) {
                $best[] = $answer;
            }
        }
        return $best;
    }

    /**
     * Choice texts of gap questions, counting from 1.
     *
     * @param DOMElement $question Question element.
     * @param string $tag selectoption or dragbox.
     * @return string[]
     */
    private static function options(DOMElement $question, string $tag): array {
        $options = [];
        foreach (self::elements($question, $tag) as $number => $option) {
            $options[$number + 1] = trim(html_to_text(self::child_text($option, 'text'), 0, false));
        }
        return $options;
    }

    /**
     * Tags of a question.
     *
     * @param DOMElement $question Question element.
     * @return string[]
     */
    private static function tags(DOMElement $question): array {
        $tags = [];
        foreach (self::elements($question, 'tags') as $list) {
            foreach (self::elements($list, 'tag') as $tag) {
                $tags[] = str_replace(',', ' ', trim(self::child_text($tag, 'text')));
            }
        }
        return array_filter($tags, fn(string $tag): bool => $tag !== '');
    }

    /**
     * HTML of a text field of the question, such as the question text, and its embedded files.
     *
     * @param DOMElement $question Question element.
     * @param string $tag Field.
     * @param array $files Files found, added as content keyed by path.
     * @return string
     */
    private static function rich_text(DOMElement $question, string $tag, array &$files): string {
        $field = self::elements($question, $tag)[0] ?? null;
        return $field ? self::text_with_files($field, $files) : '';
    }

    /**
     * HTML of an element with a text child and a format attribute, and its embedded files.
     *
     * @param DOMElement $element Element such as questiontext or answer.
     * @param array $files Files found, added as content keyed by path.
     * @return string
     */
    private static function text_with_files(DOMElement $element, array &$files): string {
        foreach (self::elements($element, 'file') as $file) {
            $name = clean_param($file->getAttribute('name'), PARAM_FILE);
            $path = clean_param($file->getAttribute('path') ?: '/', PARAM_PATH);
            $content = base64_decode(preg_replace('/\s+/', '', $file->textContent), true);
            if ($name !== '' && $content !== false && $file->getAttribute('encoding') === 'base64') {
                $files[rtrim('/' . trim($path, '/'), '/') . '/' . $name] = $content;
            }
        }
        return self::to_html(self::child_text($element, 'text'), $element->getAttribute('format'));
    }

    /**
     * Text in a Moodle XML format as HTML.
     *
     * @param string $text Text.
     * @param string $format html, moodle_auto_format, plain_text or markdown.
     * @return string
     */
    private static function to_html(string $text, string $format): string {
        $formats = ['moodle_auto_format' => FORMAT_MOODLE, 'plain_text' => FORMAT_PLAIN, 'markdown' => FORMAT_MARKDOWN];
        return self::format_html($text, (int)($formats[$format] ?? FORMAT_HTML));
    }

    /**
     * Text in a Moodle text format as HTML, keeping file links and leaving cleaning to display time.
     *
     * @param string $text Text.
     * @param int $format FORMAT_HTML, FORMAT_MOODLE, FORMAT_PLAIN or FORMAT_MARKDOWN.
     * @return string
     */
    public static function format_html(string $text, int $format): string {
        $text = trim($text);
        if ($text === '' || $format === (int)FORMAT_HTML) {
            return $text;
        }
        return trim(format_text($text, $format, [
            'context' => context_system::instance(),
            'filter' => false,
            'noclean' => true,
            'para' => false,
        ]));
    }

    /**
     * Paths of the files a text refers to, as keys.
     *
     * @param string $html Text.
     * @return array<string, true>
     */
    private static function used_files(string $html): array {
        preg_match_all('~@@PLUGINFILE@@(/[^"\'\s<>?#]+)~', $html, $matches);
        $used = [];
        foreach ($matches[1] as $path) {
            $used[rawurldecode($path)] = true;
        }
        return $used;
    }

    /**
     * Wrap the right answer.
     *
     * @param string $html Answer.
     * @return string
     */
    private static function right_answer(string $html): string {
        return html_writer::tag('p', $html, ['class' => 'block-spacedeck-rightanswer']);
    }

    /**
     * Direct child elements with a tag name.
     *
     * @param DOMElement $parent Parent.
     * @param string $tag Tag name.
     * @return DOMElement[]
     */
    private static function elements(DOMElement $parent, string $tag): array {
        $found = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->tagName === $tag) {
                $found[] = $child;
            }
        }
        return $found;
    }

    /**
     * Text of the text child of a direct child element, or of the element itself when the tag is text.
     *
     * @param DOMElement $parent Parent.
     * @param string $tag Child tag, such as name, or text for the parent's own text.
     * @return string
     */
    private static function child_text(DOMElement $parent, string $tag): string {
        $child = self::elements($parent, $tag)[0] ?? null;
        if (!$child) {
            return '';
        }
        if ($tag === 'text') {
            return $child->textContent;
        }
        $text = self::elements($child, 'text')[0] ?? null;
        return $text ? $text->textContent : $child->textContent;
    }
}
