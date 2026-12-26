<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Creates the courses, people and cards for the trial that docs/TEST_PLAN.md describes. For test sites only.
 *
 * php blocks/spacedeck/tests/real/seed.php --password='...' [--students=120] [--cards=600]
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

[$options] = cli_get_params(['password' => '', 'students' => 120, 'cards' => 600]);
if (empty($CFG->debugdeveloper)) {
    cli_error('This script creates people and courses. It only runs on a test site with developer debugging.');
}
if ($options['password'] === '') {
    cli_error('Choose a password for the people of the trial: --password=...');
}
if ($DB->record_exists('course', ['shortname' => 'DECK'])) {
    cli_error('The course DECK exists already. Delete it first.');
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$decks = $generator->get_plugin_generator('block_spacedeck');
$category = $generator->create_category(['name' => 'Memory & practice']);
$courses = [];
foreach (['DECK' => 'Cell biology A & B', 'DECK2' => 'Statistics, second course'] as $shortname => $fullname) {
    $courses[$shortname] = $generator->create_course([
        'shortname' => $shortname, 'fullname' => $fullname, 'category' => $category->id, 'numsections' => 5,
    ]);
}
$decks->create_course_deck((int)$courses['DECK']->id, [
    'deckmode' => deck::MODE_HYBRID, 'newperday' => 20, 'examdate' => time() + 30 * DAYSECS,
]);
$decks->create_course_deck((int)$courses['DECK2']->id, ['deckmode' => deck::MODE_CURATED, 'newperday' => 100]);

// People in different time zones, among them one with half an hour and the two at the ends of the day.
$zones = ['Europe/Zurich', 'America/New_York', 'Asia/Kolkata', 'Pacific/Kiritimati', 'Pacific/Pago_Pago', 'Australia/Lord_Howe'];
$people = ['sd_teacher' => ['Tara', 'Teacher', 'editingteacher'], 'sd_tutor' => ['Tom', 'Tutor', 'teacher']];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $people['sd_s' . $i] = [['Zoë', 'Łukasz', 'محمد', '王', "D'Arcy"][$i % 5], 'Learner ' . $i, 'student'];
}
$people['sd_s1'][0] = '<b>Ann</b>';
$ids = [];
foreach ($people as $username => [$firstname, $lastname, $role]) {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $ids[$username] = (int)$user->id;
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $firstname, 'lastname' => $lastname, 'timezone' => $zones[count($ids) % 6],
        'password' => hash_internal_user_password($options['password']),
    ]);
    foreach ($courses as $course) {
        $generator->enrol_user($user->id, $course->id, $role);
    }
}

// Cards of the teacher, brought in through the import in lots of 300.
$now = time();
$cards = [];
foreach (['DECK' => (int)$options['cards'], 'DECK2' => 100] as $shortname => $count) {
    $courseid = (int)$courses[$shortname]->id;
    $importer = new card_importer($courseid);
    $cards[$shortname] = [];
    for ($from = 1; $from <= $count; $from += 300) {
        $rows = '';
        for ($i = $from; $i < min($from + 300, $count + 1); $i++) {
            $rows .= "Is result $i with p<0.05 & n<30 significant?\tYes, but the sample is small (n<30). Größe, 細胞 $i\t"
                . 'topic-' . ($i % 12) . "\n";
        }
        [$checked] = $importer->check($importer->parse($rows, card_importer::FORMAT_TSV));
        $saved = $importer->save($checked, deck::SOURCE_CURATED, deck::STATUS_ACTIVE, $ids['sd_teacher'], $now - 90 * DAYSECS);
        $cards[$shortname] = array_merge($cards[$shortname], $saved);
    }
}
$sections = $DB->get_fieldset_select('course_sections', 'id', 'course = ? AND section > 0', [$courses['DECK']->id]);
foreach ($cards['DECK'] as $number => $cardid) {
    $DB->set_field('block_spacedeck_cards', 'sectionid', $sections[$number % count($sections)], ['id' => $cardid]);
}

// Each learner knows up to 200 cards, rated on the days of the last ten weeks. Every fifth has a gap in the streak.
$logs = [];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $userid = $ids['sd_s' . $i];
    foreach (array_slice($cards['DECK'], $i % 50, 200) as $number => $cardid) {
        $reviewed = $now - ($number % 70) * DAYSECS - $number * 60;
        if ($i % 5 === 0 && $number % 70 === 3) {
            continue;
        }
        $decks->create_state($cardid, $userid, $reviewed + (1 + $number % 9) * DAYSECS, $reviewed);
        $logs[] = (object)[
            'userid' => $userid, 'cardid' => $cardid, 'courseid' => $courses['DECK']->id, 'rating' => 1 + $number % 4,
            'state' => 'new', 'elapseddays' => 0, 'scheduleddays' => 3, 'responsetimems' => 4000, 'timecreated' => $reviewed,
        ];
    }
}
$DB->insert_records('block_spacedeck_logs', $logs);

// Suggestions, votes and flags for the teacher to work through.
for ($i = 1; $i <= 40; $i++) {
    $card = $decks->create_card([
        'courseid' => $courses['DECK']->id, 'source' => deck::SOURCE_STUDENT, 'creatorid' => $ids['sd_s' . ($i % 20 + 1)],
        'status' => deck::STATUS_PENDING, 'fronthtml' => "<p>Suggestion $i: what does p&lt;0.05 mean?</p>",
        'backhtml' => '<p>A small chance under the null hypothesis.</p>',
    ]);
    $DB->insert_record('block_spacedeck_flags', (object)[
        'cardid' => $cards['DECK'][$i], 'userid' => $ids['sd_s' . ($i % 20 + 1)], 'reason' => 'unclear',
        'details' => 'Is it n<30 or n>30?', 'resolved' => 0, 'timecreated' => $now, 'timemodified' => $now,
    ]);
}
cli_writeln("Courses {$courses['DECK']->id} and {$courses['DECK2']->id}, " . count($cards['DECK']) . ' and '
    . count($cards['DECK2']) . ' cards, ' . count($logs) . ' ratings.');
