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
 * Backup steps of the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure of the course deck in a backup.
 *
 * Without user data only the shared deck is kept: teacher cards and learner cards already in the deck. With user
 * data, personal cards from quiz mistakes, waiting suggestions, memory states, review logs, votes and reports come too.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_spacedeck_block_structure_step extends backup_block_structure_step {
    /**
     * Define the structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('users');

        $spacedeck = new backup_nested_element('spacedeck', ['id'], null);
        $cards = new backup_nested_element('cards');
        $card = new backup_nested_element('card', ['id'], [
            'sectionid', 'source', 'ownerid', 'questionid', 'cmid', 'attemptid', 'creatorid', 'fronthtml',
            'fronthtmlformat', 'backhtml', 'backhtmlformat', 'tags', 'status', 'votes', 'timecreated', 'timemodified',
        ]);
        $states = new backup_nested_element('states');
        $state = new backup_nested_element('state', ['id'], [
            'userid', 'difficulty', 'stability', 'retrievability', 'reps', 'lapses', 'state', 'lastreview', 'nextdue',
            'timecreated', 'timemodified',
        ]);
        $logs = new backup_nested_element('logs');
        $log = new backup_nested_element('log', ['id'], [
            'userid', 'rating', 'state', 'elapseddays', 'scheduleddays', 'responsetimems', 'timecreated',
        ]);
        $votes = new backup_nested_element('upvotes');
        $vote = new backup_nested_element('upvote', ['id'], ['userid', 'timecreated']);
        $flags = new backup_nested_element('flags');
        $flag = new backup_nested_element('flag', ['id'], [
            'userid', 'reason', 'details', 'resolved', 'timecreated', 'timemodified',
        ]);

        $spacedeck->add_child($cards);
        $cards->add_child($card);
        $card->add_child($states);
        $states->add_child($state);
        $card->add_child($logs);
        $logs->add_child($log);
        $card->add_child($votes);
        $votes->add_child($vote);
        $card->add_child($flags);
        $flags->add_child($flag);

        $spacedeck->set_source_array([(object)['id' => $this->task->get_blockid()]]);
        if ($userinfo) {
            $card->set_source_table('block_spacedeck_cards', ['courseid' => backup::VAR_COURSEID], 'id ASC');
            $state->set_source_table('block_spacedeck_state', ['cardid' => backup::VAR_PARENTID], 'id ASC');
            $log->set_source_table('block_spacedeck_logs', ['cardid' => backup::VAR_PARENTID], 'id ASC');
            $vote->set_source_table('block_spacedeck_votes', ['cardid' => backup::VAR_PARENTID], 'id ASC');
            $flag->set_source_table('block_spacedeck_flags', ['cardid' => backup::VAR_PARENTID], 'id ASC');
        } else {
            $card->set_source_sql(
                "SELECT *
                   FROM {block_spacedeck_cards}
                  WHERE courseid = ?
                    AND (source = ? OR (source = ? AND status = ?))
               ORDER BY id ASC",
                [
                    backup::VAR_COURSEID,
                    backup_helper::is_sqlparam(\block_spacedeck\local\deck::SOURCE_CURATED),
                    backup_helper::is_sqlparam(\block_spacedeck\local\deck::SOURCE_STUDENT),
                    backup_helper::is_sqlparam(\block_spacedeck\local\deck::STATUS_ACTIVE),
                ]
            );
        }

        $coursecontextid = \context_course::instance($this->get_courseid())->id;
        $card->annotate_files('block_spacedeck', \block_spacedeck\local\card_files::AREA_FRONT, 'id', $coursecontextid);
        $card->annotate_files('block_spacedeck', \block_spacedeck\local\card_files::AREA_BACK, 'id', $coursecontextid);
        $card->annotate_ids('user', 'creatorid');
        $card->annotate_ids('user', 'ownerid');
        $state->annotate_ids('user', 'userid');
        $log->annotate_ids('user', 'userid');
        $vote->annotate_ids('user', 'userid');
        $flag->annotate_ids('user', 'userid');

        return $this->prepare_block_structure($spacedeck);
    }
}
