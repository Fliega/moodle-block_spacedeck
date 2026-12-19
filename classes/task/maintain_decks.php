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

namespace block_spacedeck\task;

use block_spacedeck\ingestion\quiz_extractor;
use block_spacedeck\local\deck;
use core\task\scheduled_task;

/**
 * Releases quiz cards once the quiz review shows the right answer, and moves schedules past pauses that ended.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class maintain_decks extends scheduled_task {
    /**
     * Name of the task, shown on the scheduled tasks page.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_maintaindecks', 'block_spacedeck');
    }

    /**
     * Run both maintenance jobs.
     *
     * @return void
     */
    public function execute(): void {
        if (!get_config('block_spacedeck', 'enabled')) {
            mtrace('SpaceDeck is disabled on this site.');
            return;
        }
        $now = time();
        $released = quiz_extractor::release_pending_cards();
        mtrace("Quiz cards released: {$released}.");
        $settled = $this->settle_ended_pauses($now);
        mtrace("Course decks moved past an ended pause: {$settled}.");
    }

    /**
     * Apply every pause window that has ended since it was last applied.
     *
     * @param int $now Current time.
     * @return int Number of course decks changed.
     */
    private function settle_ended_pauses(int $now): int {
        global $DB;
        $sql = "SELECT bi.id, bi.configdata, ctx.instanceid AS courseid
                  FROM {block_instances} bi
                  JOIN {context} ctx ON ctx.id = bi.parentcontextid AND ctx.contextlevel = :courselevel
                 WHERE bi.blockname = :blockname
                   AND ctx.instanceid <> :siteid";
        $instances = $DB->get_recordset_sql($sql, [
            'courselevel' => CONTEXT_COURSE,
            'blockname' => 'spacedeck',
            'siteid' => SITEID,
        ]);
        $settled = 0;
        foreach ($instances as $instance) {
            $raw = deck::unpack_config((string)$instance->configdata);
            $config = deck::resolve_config($raw);
            if (!$raw || !$config->freezeend || $config->freezeend > $now || $config->freezeend <= $config->pauseshiftedto) {
                continue;
            }
            $courseid = (int)$instance->courseid;
            if (deck::settle_pauses($courseid, $config, $config, $now)) {
                $raw->pauseshiftedto = $config->pauseshiftedto;
                $raw->freezenowsince = $config->freezenowsince;
                deck::save_instance_config((int)$instance->id, $courseid, $raw);
                $settled++;
            }
        }
        $instances->close();
        return $settled;
    }
}
