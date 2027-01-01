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
 * Restore steps of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_spacedeck\local\card_files;
use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;
use block_spacedeck\scheduler\fsrs_engine;

/**
 * Restores cards, and with user data the learners' progress, votes and reports.
 *
 * Cards are added to the target course even when it already has a SpaceDeck block, so importing a course brings its
 * cards along. Links to sections, activities, questions and quiz attempts are mapped once the whole course is
 * restored; links that cannot be mapped are cleared. Exam dates and pause windows move with the course start date.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_spacedeck_block_structure_step extends restore_structure_step {
    /** @var string Mapping name of cards, also used by the card events. */
    private const CARD = 'block_spacedeck_card';

    /** @var string[] Date settings of the block that move with the course start date. */
    private const DATE_SETTINGS = ['examdate', 'freezestart', 'freezeend'];

    /**
     * Paths to restore.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [new restore_path_element(self::CARD, '/block/spacedeck/cards/card')];
        if ($this->get_setting_value('users')) {
            $paths[] = new restore_path_element('block_spacedeck_state', '/block/spacedeck/cards/card/states/state');
            $paths[] = new restore_path_element('block_spacedeck_log', '/block/spacedeck/cards/card/logs/log');
            $paths[] = new restore_path_element('block_spacedeck_vote', '/block/spacedeck/cards/card/upvotes/upvote');
            $paths[] = new restore_path_element('block_spacedeck_flag', '/block/spacedeck/cards/card/flags/flag');
        }
        return $paths;
    }

    /**
     * Restore one card. Personal cards of learners who are not restored are skipped with their children.
     *
     * Section, activity, question and attempt ids keep their old values until {@see after_restore()} maps them.
     *
     * @param array $data Card data.
     * @return int|null SKIP_ALL_CHILDREN when the card is skipped.
     */
    public function process_block_spacedeck_card($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;

        // A backup file can be changed by hand, and may come from anybody.
        $known = [deck::SOURCE_CURATED, deck::SOURCE_QUIZ, deck::SOURCE_STUDENT];
        if (!in_array($data->source, $known, true) || ($data->source === deck::SOURCE_QUIZ && empty($data->ownerid))) {
            // Without its owner a card from a quiz would show the right answer to everybody.
            return self::SKIP_ALL_CHILDREN;
        }
        if (!in_array($data->status, [deck::STATUS_ACTIVE, deck::STATUS_PENDING, deck::STATUS_HIDDEN], true)) {
            $data->status = deck::STATUS_HIDDEN;
        }
        foreach (['fronthtmlformat', 'backhtmlformat'] as $field) {
            $formats = [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN];
            $data->$field = in_array((int)$data->$field, $formats, true) ? (int)$data->$field : FORMAT_HTML;
        }
        $data->tags = card_importer::clean_tags((string)$data->tags . ',');

        if (!empty($data->ownerid)) {
            $ownerid = $this->get_mappingid('user', $data->ownerid);
            if (!$ownerid) {
                return self::SKIP_ALL_CHILDREN;
            }
            $data->ownerid = (int)$ownerid;
        } else {
            $data->ownerid = null;
        }
        $data->creatorid = empty($data->creatorid) ? 0 : (int)$this->get_mappingid('user', $data->creatorid, 0);
        $data->courseid = $this->get_courseid();
        if (!$this->get_setting_value('users')) {
            $data->votes = 0;
        }
        foreach (['sectionid', 'questionid', 'cmid', 'attemptid'] as $field) {
            $data->$field = empty($data->$field) ? null : (int)$data->$field;
        }
        unset($data->id);

        $newid = $DB->insert_record('block_spacedeck_cards', $data);
        $this->set_mapping(self::CARD, $oldid, $newid, true, $this->old_course_contextid());
        return null;
    }

    /**
     * Restore a learner's memory state of a card.
     *
     * @param array $data State data.
     * @return void
     */
    public function process_block_spacedeck_state($data) {
        global $DB;
        $data = $this->with_card_and_user((object)$data);
        if ($data !== null && self::is_memory_state($data->state)) {
            // Values the scheduler can work with.
            $data->difficulty = self::within($data->difficulty, 1, 10);
            $data->stability = self::within($data->stability, 0.1, 36500);
            $data->retrievability = self::within($data->retrievability, 0, 1);
            foreach (['reps', 'lapses', 'lastreview', 'nextdue'] as $field) {
                $data->$field = (int)self::within($data->$field, 0, 9999999999);
            }
            $DB->insert_record('block_spacedeck_state', $data);
        }
    }

    /**
     * Restore one review log row.
     *
     * @param array $data Log data.
     * @return void
     */
    public function process_block_spacedeck_log($data) {
        global $DB;
        $data = $this->with_card_and_user((object)$data);
        $rating = (int)($data->rating ?? 0);
        $israting = $rating >= fsrs_engine::RATING_AGAIN && $rating <= fsrs_engine::RATING_EASY;
        if ($data !== null && $israting && self::is_memory_state($data->state)) {
            $data->courseid = $this->get_courseid();
            $data->responsetimems = (int)self::within($data->responsetimems, 0, HOURSECS * 1000);
            $data->elapseddays = self::within($data->elapseddays, 0, 36500);
            $data->scheduleddays = self::within($data->scheduleddays, 0, 36500);
            $DB->insert_record('block_spacedeck_logs', $data);
        }
    }

    /**
     * Restore a vote.
     *
     * @param array $data Vote data.
     * @return void
     */
    public function process_block_spacedeck_vote($data) {
        global $DB;
        $data = $this->with_card_and_user((object)$data);
        if ($data !== null) {
            $DB->insert_record('block_spacedeck_votes', $data);
        }
    }

    /**
     * Restore a report on a card.
     *
     * @param array $data Report data.
     * @return void
     */
    public function process_block_spacedeck_flag($data) {
        global $DB;
        $data = $this->with_card_and_user((object)$data);
        if ($data !== null) {
            $data->reason = in_array($data->reason, deck::FLAG_REASONS, true) ? $data->reason : 'other';
            $DB->insert_record('block_spacedeck_flags', $data);
        }
    }

    /**
     * Map ids that point outside the deck, recount votes, move block dates and clear the settings cache.
     *
     * @return void
     */
    protected function after_restore() {
        global $DB;
        $courseid = $this->get_courseid();
        $cardids = $DB->get_records_menu(
            'backup_ids_temp',
            ['backupid' => $this->get_restoreid(), 'itemname' => self::CARD],
            '',
            'itemid, newitemid'
        );
        foreach ($cardids as $newid) {
            $card = $DB->get_record('block_spacedeck_cards', ['id' => $newid]);
            if ($card) {
                $this->map_card_links($card);
            }
        }
        $this->move_block_dates();
        deck::purge_course_config($courseid);
    }

    /**
     * Restore the files of the restored cards into the new course context.
     *
     * @return void
     */
    protected function after_execute() {
        foreach (card_files::AREAS as $area) {
            $this->add_related_files('block_spacedeck', $area, self::CARD, $this->old_course_contextid());
        }
    }

    /**
     * Context id of the course in the backup, where card files came from.
     *
     * @return int
     */
    private function old_course_contextid(): int {
        return (int)$this->task->get_info()->original_course_contextid;
    }

    /**
     * Point a restored card at the restored section, activity, question and attempt.
     *
     * @param stdClass $card Restored card with the old ids.
     * @return void
     */
    private function map_card_links(stdClass $card): void {
        global $DB;
        $update = (object)[
            'id' => (int)$card->id,
            'sectionid' => $this->mapped_or_null('course_section', $card->sectionid),
            'cmid' => $this->mapped_or_null('course_module', $card->cmid),
            'attemptid' => $this->mapped_or_null('quiz_attempt', $card->attemptid),
            'questionid' => $this->mapped_or_null('question', $card->questionid),
            'votes' => $DB->count_records('block_spacedeck_votes', ['cardid' => (int)$card->id]),
        ];
        if (
            $update->questionid === null && $card->questionid && $this->task->is_samesite() &&
            $DB->record_exists('question', ['id' => (int)$card->questionid])
        ) {
            $update->questionid = (int)$card->questionid;
        }
        if ($card->source === deck::SOURCE_QUIZ && $card->status === deck::STATUS_PENDING && $update->attemptid === null) {
            // Without its attempt the quiz review rules can no longer be checked, so the card stays out of the deck.
            $update->status = deck::STATUS_HIDDEN;
        }
        $DB->update_record('block_spacedeck_cards', $update);
    }

    /**
     * New id of a mapped item, or null when it was not restored.
     *
     * @param string $itemname Mapping name.
     * @param mixed $oldid Old id, or null.
     * @return int|null
     */
    private function mapped_or_null(string $itemname, $oldid): ?int {
        if (empty($oldid)) {
            return null;
        }
        $newid = $this->get_mappingid($itemname, $oldid);
        return $newid ? (int)$newid : null;
    }

    /**
     * Keep a number between two limits.
     *
     * @param mixed $value Value from the file.
     * @param float $min Lowest value.
     * @param float $max Highest value.
     * @return float
     */
    private static function within($value, float $min, float $max): float {
        return min($max, max($min, (float)$value));
    }

    /**
     * Whether the file names a state the scheduler knows.
     *
     * @param mixed $state Name from the file.
     * @return bool
     */
    private static function is_memory_state($state): bool {
        return in_array($state, [
            fsrs_engine::STATE_NEW,
            fsrs_engine::STATE_LEARNING,
            fsrs_engine::STATE_REVIEW,
            fsrs_engine::STATE_RELEARNING,
        ], true);
    }

    /**
     * Move the exam date and pause window of the restored block with the course start date.
     *
     * Pauses that ended before the restore are marked as applied, because the restored schedules already carry them.
     *
     * @return void
     */
    private function move_block_dates(): void {
        global $DB;
        $blockid = $this->task->get_blockid();
        if (!$blockid) {
            return;
        }
        $configdata = (string)$DB->get_field('block_instances', 'configdata', ['id' => $blockid]);
        $config = deck::unpack_config($configdata);
        if ($config === null) {
            return;
        }
        foreach (self::DATE_SETTINGS as $setting) {
            if (!empty($config->$setting)) {
                $config->$setting = (int)$this->apply_date_offset($config->$setting);
            }
        }
        $now = time();
        $config->pauseshiftedto = $now;
        $config->freezenowsince = empty($config->freezenow) ? 0 : $now;
        deck::save_instance_config($blockid, $this->get_courseid(), $config);
    }

    /**
     * Data with the new card id and the restored user id, or null when the learner was not restored.
     *
     * @param stdClass $data Child data with userid.
     * @return stdClass|null
     */
    private function with_card_and_user(stdClass $data): ?stdClass {
        $data->cardid = $this->get_new_parentid(self::CARD);
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->cardid || !$data->userid) {
            return null;
        }
        unset($data->id);
        return $data;
    }
}
