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
use core\task\adhoc_task;
use core\task\manager;

/**
 * Builds the cards for the missed questions of one quiz attempt, outside the learner's submit request.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class extract_attempt extends adhoc_task {
    /**
     * Queue the extraction of an attempt, once even when several quiz events arrive for it.
     *
     * @param int $attemptid Quiz attempt.
     * @return void
     */
    public static function queue(int $attemptid): void {
        $task = new self();
        $task->set_component('block_spacedeck');
        $task->set_custom_data(['attemptid' => $attemptid]);
        manager::queue_adhoc_task($task, true);
    }

    /**
     * Name of the task, shown in the task logs.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_extractattempt', 'block_spacedeck');
    }

    /**
     * Run the extraction.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $attemptid = (int)($data->attemptid ?? 0);
        if ($attemptid) {
            $cards = quiz_extractor::process_attempt($attemptid);
            mtrace("Quiz attempt {$attemptid}: {$cards} cards created or refreshed.");
        }
    }
}
