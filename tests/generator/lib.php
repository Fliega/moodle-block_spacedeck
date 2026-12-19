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
 * Data generator for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_spacedeck_generator extends testing_block_generator {
    /**
     * Add a SpaceDeck block to a course and clear the cached course settings.
     *
     * @param int $courseid Course.
     * @param array $config Block settings to store.
     * @return stdClass Block instance record.
     */
    public function create_course_deck(int $courseid, array $config = []): stdClass {
        $block = $this->create_instance([
            'parentcontextid' => context_course::instance($courseid)->id,
            'configdata' => base64_encode(serialize((object)$config)),
        ]);
        \block_spacedeck\local\deck::purge_course_config($courseid);
        return $block;
    }

    /**
     * Add a SpaceDeck block to a course from a record (used by Behat).
     *
     * @param array $record Course id under courseid plus any block settings.
     * @return stdClass Block instance record.
     */
    public function create_deck(array $record): stdClass {
        $courseid = (int)$record['courseid'];
        unset($record['courseid']);
        foreach (['examdate', 'freezestart', 'freezeend'] as $datefield) {
            if (isset($record[$datefield]) && !is_numeric($record[$datefield])) {
                $record[$datefield] = strtotime($record[$datefield]);
            }
        }
        return $this->create_course_deck($courseid, $record);
    }

    /**
     * Create a card.
     *
     * @param array $record Card fields; courseid is required.
     * @return stdClass Card record.
     */
    public function create_card(array $record): stdClass {
        global $DB;
        $now = time();
        $card = (object)($record + [
            'source' => 'curated',
            'creatorid' => 2,
            'fronthtml' => 'Front',
            'fronthtmlformat' => FORMAT_HTML,
            'backhtml' => 'Back',
            'backhtmlformat' => FORMAT_HTML,
            'status' => 'active',
            'votes' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $card->id = (int)$DB->insert_record('block_spacedeck_cards', $card);
        return $card;
    }

    /**
     * Give a learner a studied memory state for a card.
     *
     * @param int $cardid Card.
     * @param int $userid Learner.
     * @param int $nextdue When the card is next due.
     * @param int $lastreview When it was last rated.
     * @return stdClass State record.
     */
    public function create_state(int $cardid, int $userid, int $nextdue, int $lastreview = 0): stdClass {
        global $DB;
        $lastreview = $lastreview ?: $nextdue - 4 * DAYSECS;
        $state = (object)[
            'userid' => $userid,
            'cardid' => $cardid,
            'difficulty' => 5,
            'stability' => 4,
            'retrievability' => 0.9,
            'reps' => 2,
            'lapses' => 0,
            'state' => 'review',
            'lastreview' => $lastreview,
            'nextdue' => $nextdue,
            'timecreated' => $lastreview,
            'timemodified' => $lastreview,
        ];
        $state->id = (int)$DB->insert_record('block_spacedeck_state', $state);
        return $state;
    }

    /**
     * Give a learner a studied memory state for a card, from a record as Behat passes it.
     *
     * @param array $record cardid, userid, nextdue and optional lastreview.
     * @return stdClass State record.
     */
    public function create_memory_state(array $record): stdClass {
        return $this->create_state(
            (int)$record['cardid'],
            (int)$record['userid'],
            (int)$record['nextdue'],
            (int)($record['lastreview'] ?? 0)
        );
    }
}
