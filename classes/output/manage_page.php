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

namespace block_spacedeck\output;

use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;
use block_spacedeck\local\insights;
use block_spacedeck\local\moderation;
use block_spacedeck\local\question_bank_import;
use context_course;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use moodle_url;
use stdClass;

/**
 * Deck management page: shared cards with moderation, learner reports, import and the class memory report.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manage_page implements renderable, templatable {
    /** @var string Shared cards. */
    public const TAB_CARDS = 'cards';

    /** @var string Open learner reports. */
    public const TAB_REPORTS = 'reports';

    /** @var string Import from text. */
    public const TAB_IMPORT = 'import';

    /** @var string Class memory report. */
    public const TAB_MEMORY = 'memory';

    /** @var int Cards per page. */
    public const PER_PAGE = 25;

    /** @var int Characters of a card side shown in the list. */
    private const PREVIEW_LENGTH = 160;

    /** @var context_course Course context. */
    private context_course $context;

    /** @var stdClass Resolved deck settings. */
    private stdClass $config;

    /** @var moderation Moderation helper. */
    private moderation $moderation;

    /** @var string Current tab. */
    private string $tab;

    /** @var string Status filter of the card list. */
    private string $filter;

    /** @var int Page of the card list, from 0. */
    private int $page;

    /**
     * Page for one course.
     *
     * @param context_course $context Course context.
     * @param stdClass $config Resolved deck settings.
     * @param moderation $moderation Moderation helper of the course.
     * @param string $tab Current tab, one of {@see tabs_for()}.
     * @param string $filter Status filter, one of moderation::FILTERS.
     * @param int $page Page of the card list.
     */
    public function __construct(
        context_course $context,
        stdClass $config,
        moderation $moderation,
        string $tab,
        string $filter,
        int $page
    ) {
        $this->context = $context;
        $this->config = $config;
        $this->moderation = $moderation;
        $this->tab = $tab;
        $this->filter = $filter;
        $this->page = $page;
    }

    /**
     * Tabs a user may open in a course.
     *
     * @param context_course $context Course context.
     * @return string[]
     */
    public static function tabs_for(context_course $context): array {
        $tabs = [];
        if (has_capability('block/spacedeck:managecards', $context)) {
            $tabs = [self::TAB_CARDS, self::TAB_REPORTS, self::TAB_IMPORT];
        }
        if (has_capability('block/spacedeck:viewanalytics', $context)) {
            $tabs[] = self::TAB_MEMORY;
        }
        return $tabs;
    }

    /**
     * URL of the page with the given parameters.
     *
     * @param array $params Extra parameters.
     * @return moodle_url
     */
    private function url(array $params = []): moodle_url {
        return new moodle_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $this->context->instanceid] + $params);
    }

    /**
     * Data for block_spacedeck/manage_deck.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $courseid = (int)$this->context->instanceid;
        $counts = array_fill_keys(moderation::FILTERS, 0);
        $openflags = 0;
        if (has_capability('block/spacedeck:managecards', $this->context)) {
            $counts = $this->moderation->count_by_status();
            $openflags = $this->moderation->count_open_flags();
        }
        $badges = [self::TAB_CARDS => $counts[deck::STATUS_PENDING], self::TAB_REPORTS => $openflags];
        $tabs = [];
        foreach (self::tabs_for($this->context) as $tab) {
            $tabs[] = [
                'key' => $tab,
                'label' => get_string('tab_' . $tab, 'block_spacedeck'),
                'url' => $this->url(['tab' => $tab])->out(false),
                'active' => $tab === $this->tab,
                'badge' => $badges[$tab] ?? 0,
            ];
        }
        $data = [
            'courseid' => $courseid,
            'tabs' => $tabs,
            'mode' => deck::modes()[$this->config->deckmode],
            'frozen' => deck::is_frozen($this->config, time()),
            'sesskey' => sesskey(),
            'actionurl' => $this->url()->out(false),
            'iscards' => false,
            'isreports' => false,
            'isimport' => false,
            'ismemory' => false,
        ];
        $data['is' . $this->tab] = true;
        return $data + match ($this->tab) {
            self::TAB_CARDS => $this->export_cards($output, $counts),
            self::TAB_REPORTS => $this->export_reports(),
            self::TAB_IMPORT => $this->export_import(),
            default => $this->export_memory(),
        };
    }

    /**
     * Shared cards with status filters and paging.
     *
     * @param renderer_base $output Renderer.
     * @param int[] $counts Cards per status.
     * @return array
     */
    private function export_cards(renderer_base $output, array $counts): array {
        $filters = [];
        foreach (moderation::FILTERS as $filter) {
            $filters[] = [
                'label' => get_string('filter_' . $filter, 'block_spacedeck'),
                'count' => $counts[$filter],
                'url' => $this->url(['tab' => self::TAB_CARDS, 'status' => $filter])->out(false),
                'active' => $filter === $this->filter,
            ];
        }
        [$cards, $total] = $this->moderation->list_cards($this->filter, $this->page * self::PER_PAGE, self::PER_PAGE);
        $sections = insights::section_names((int)$this->context->instanceid);
        $returnurl = $this->url(['tab' => self::TAB_CARDS, 'status' => $this->filter, 'page' => $this->page]);
        $rows = array_map(fn(stdClass $card): array => $this->export_card_row($card, $sections), $cards);
        $pagingbar = $output->paging_bar(
            $total,
            $this->page,
            self::PER_PAGE,
            $this->url(['tab' => self::TAB_CARDS, 'status' => $this->filter])
        );
        return [
            'filters' => $filters,
            'cards' => $rows,
            'hascards' => (bool)$rows,
            'pagingbar' => $pagingbar,
            'returnurl' => $returnurl->out_as_local_url(false),
            'addurl' => $this->url(['action' => 'edit', 'cardid' => 0])->out(false),
            'personalcards' => $this->moderation->count_personal_cards(),
            'pendinghelp' => $this->filter === deck::STATUS_PENDING,
            'promotevotes' => deck::promote_votes(),
        ];
    }

    /**
     * One row of the card list.
     *
     * @param stdClass $card Card with openflags.
     * @param string[] $sections Section names keyed by id.
     * @return array
     */
    private function export_card_row(stdClass $card, array $sections): array {
        $status = (string)$card->status;
        return [
            'id' => (int)$card->id,
            'front' => $this->preview((string)$card->fronthtml, (int)$card->fronthtmlformat),
            'back' => $this->preview((string)$card->backhtml, (int)$card->backhtmlformat),
            'tags' => array_map(
                fn(string $tag): string => deck::plain_name($tag, $this->context),
                deck::split_tags((string)$card->tags)
            ),
            'section' => $card->sectionid ? ($sections[(int)$card->sectionid] ?? '') : '',
            'source' => get_string('source_' . $card->source, 'block_spacedeck'),
            'statuslabel' => get_string('status_' . $status, 'block_spacedeck'),
            'statustone' => match ($status) {
                deck::STATUS_ACTIVE => 'success',
                deck::STATUS_PENDING => 'warning',
                default => 'secondary',
            },
            'votes' => (int)$card->votes,
            'isstudent' => $card->source === deck::SOURCE_STUDENT,
            'openflags' => (int)$card->openflags,
            'canapprove' => $status === deck::STATUS_PENDING,
            'canhide' => $status !== deck::STATUS_HIDDEN,
            'canshow' => $status === deck::STATUS_HIDDEN,
            'editurl' => $this->url(['action' => 'edit', 'cardid' => (int)$card->id])->out(false),
            'created' => userdate((int)$card->timecreated, get_string('strftimedatefullshort', 'core_langconfig')),
        ];
    }

    /**
     * Open learner reports.
     *
     * @return array
     */
    private function export_reports(): array {
        $reports = [];
        $known = $this->known_learners();
        foreach ($this->moderation->open_flags() as $flag) {
            $isknown = $known === null || isset($known[(int)$flag->reporterid]);
            $reports[] = [
                'cardid' => (int)$flag->cardid,
                'front' => $this->preview((string)$flag->fronthtml, (int)$flag->fronthtmlformat),
                'reason' => get_string('flag_' . $flag->reason, 'block_spacedeck'),
                'details' => (string)$flag->details,
                'hasdetails' => trim((string)$flag->details) !== '',
                'reporter' => $isknown ? fullname($flag) : get_string('othergroup', 'block_spacedeck'),
                'reporterurl' => $isknown ? (new moodle_url('/user/view.php', [
                    'id' => (int)$flag->reporterid, 'course' => $this->context->instanceid,
                ]))->out(false) : null,
                'time' => userdate((int)$flag->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
                'ispersonal' => $flag->ownerid !== null,
                'canhide' => $flag->ownerid === null && $flag->status !== deck::STATUS_HIDDEN,
                'editurl' => $flag->ownerid === null ?
                    $this->url(['action' => 'edit', 'cardid' => (int)$flag->cardid])->out(false) : null,
            ];
        }
        return [
            'reports' => $reports,
            'hasreports' => (bool)$reports,
            'returnurl' => $this->url(['tab' => self::TAB_REPORTS])->out_as_local_url(false),
        ];
    }

    /**
     * People whose names the current user may see in this course.
     *
     * With separate groups and without the right to see all of them, these are the members of the own groups. Groups made only
     * for messages do not count.
     *
     * @return array<int, bool>|null User ids as keys, or null for everybody.
     */
    private function known_learners(): ?array {
        global $USER;
        $course = get_course((int)$this->context->instanceid);
        if (
            (int)groups_get_course_groupmode($course) !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $this->context)
        ) {
            return null;
        }
        $known = [(int)$USER->id => true];
        foreach (groups_get_all_groups((int)$course->id, (int)$USER->id, 0, 'g.*', true, true) as $group) {
            $known += array_fill_keys(array_map('intval', array_keys($group->members)), true);
        }
        return $known;
    }

    /**
     * Import form values.
     *
     * @return array
     */
    private function export_import(): array {
        $banks = [];
        foreach ((new question_bank_import((int)$this->context->instanceid))->categories() as $category) {
            if (!$category->count) {
                continue;
            }
            $banks[$category->bank] ??= ['name' => $category->bank, 'categories' => []];
            $banks[$category->bank]['categories'][] = [
                'id' => $category->id,
                'label' => get_string('questioncount', 'block_spacedeck', $category),
            ];
        }
        return [
            'maxcards' => card_importer::MAX_CARDS,
            'maxsize' => display_size(card_importer::MAX_CONTENT_BYTES),
            'maxxmlsize' => display_size(card_importer::MAX_XML_BYTES),
            'listurl' => $this->url(['tab' => self::TAB_CARDS])->out(false),
            'banks' => array_values($banks),
            'hasbanks' => (bool)$banks,
        ];
    }

    /**
     * Class memory report.
     *
     * @return array
     */
    private function export_memory(): array {
        $topics = [];
        foreach (insights::class_memory((int)$this->context->instanceid, $this->config) as $topic) {
            $topics[] = [
                'name' => deck::plain_name($topic->name, $this->context),
                'cards' => $topic->cards,
                'learners' => $topic->learners,
                'reviews' => $topic->reviews,
                'stability' => format_float($topic->stability, 1),
                'lapserate' => format_float($topic->lapserate * 100, 0),
                'level' => $topic->level,
            ];
        }
        $legend = [];
        foreach (range(0, 4) as $level) {
            $legend[] = ['level' => $level, 'label' => get_string('heat_' . $level, 'block_spacedeck')];
        }
        return [
            'topics' => $topics,
            'hastopics' => (bool)$topics,
            'legend' => $legend,
            'minlearners' => insights::MIN_LEARNERS,
        ];
    }

    /**
     * Short plain text of a card side.
     *
     * @param string $html Card side.
     * @param int $format Text format.
     * @return string
     */
    private function preview(string $html, int $format): string {
        $formatted = format_text($html, $format, ['context' => $this->context, 'filter' => false]);
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $formatted)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return deck::shorten(trim(preg_replace('/\s+/u', ' ', $text)), self::PREVIEW_LENGTH);
    }
}
