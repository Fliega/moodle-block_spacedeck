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

use block_spacedeck\local\deck;
use block_spacedeck\local\moderation;
use context_course;

#[\PHPUnit\Framework\Attributes\CoversClass(block_widget::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(manage_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mobile::class)]
/**
 * Tests for the block widget, the deck page and the Moodle App view.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\output\block_widget
 * @covers     \block_spacedeck\output\manage_page
 * @covers     \block_spacedeck\output\mobile
 */
final class output_test extends \advanced_testcase {
    /**
     * A learner sees counters and the player; a teacher also sees the deck links.
     *
     * @return void
     */
    public function test_course_widget(): void {
        global $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_COLLABORATIVE]);
        $config = deck::course_config((int)$course->id);
        $due = $generator->create_card(['courseid' => $course->id]);
        $generator->create_card(['courseid' => $course->id]);
        $generator->create_state((int)$due->id, (int)$student->id, time() - 60);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);

        $this->setUser($student);
        $data = (new block_widget((int)$course->id, (int)$student->id, $config, time()))->export_for_template($output);
        $this->assertTrue($data['canstudy']);
        $this->assertNull($data['teacher']);
        $this->assertSame(1, $data['due']);
        $this->assertSame(1, $data['new']);
        $this->assertTrue($data['cansuggest']);
        $this->assertSame(2, $data['readiness']['cards']);
        $html = $output->render_from_template('block_spacedeck/block_widget', $data);
        $this->assertStringContainsString('data-region="player"', $html);
        $this->assertStringContainsString('data-region="focus-template"', $html);

        $this->setUser($teacher);
        $data = (new block_widget((int)$course->id, (int)$teacher->id, $config, time()))->export_for_template($output);
        $this->assertNotEmpty($data['teacher']['manageurl']);
        $this->assertNotEmpty($data['teacher']['memoryurl']);
    }

    /**
     * Learners are asked for votes only where votes decide: in a deck with learner cards, on a site that counts votes.
     *
     * @return void
     */
    public function test_voting_in_widget(): void {
        global $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $modes = [[deck::MODE_COLLABORATIVE, 3, true], [deck::MODE_COLLABORATIVE, 0, false], [deck::MODE_HYBRID, 3, false]];
        foreach ($modes as [$mode, $votes, $expected]) {
            set_config('promotevotes', $votes, 'block_spacedeck');
            $course = $this->getDataGenerator()->create_course();
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $generator->create_course_deck((int)$course->id, ['deckmode' => $mode]);
            $generator->create_card([
                'courseid' => $course->id,
                'source' => deck::SOURCE_STUDENT,
                'status' => deck::STATUS_PENDING,
            ]);
            $PAGE->set_url('/course/view.php', ['id' => $course->id]);
            $this->setUser($student);
            $widget = new block_widget((int)$course->id, (int)$student->id, deck::course_config((int)$course->id), time());
            $data = $widget->export_for_template($output);
            $this->assertSame($expected, $data['canvote'], "$mode with $votes votes");
            $this->assertSame($expected ? 1 : 0, $data['tovote']);
            $html = $output->render_from_template('block_spacedeck/block_widget', $data);
            $this->assertSame($expected, str_contains($html, 'data-action="vote-list"'));
            $this->assertStringContainsString('data-promotevotes="' . $data['promotevotes'] . '"', $html);
        }
    }

    /**
     * The section filter leaves out sections that are hidden from the learner.
     *
     * @return void
     */
    public function test_section_filter_hides_hidden_sections(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 3], ['createsections' => true]);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->get_plugin_generator('block_spacedeck')->create_course_deck((int)$course->id);
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 2], '*', MUST_EXIST);
        course_update_section($course, $section, ['name' => 'Secret exam topics', 'visible' => 0]);
        $config = deck::course_config((int)$course->id);
        $names = function (\stdClass $user) use ($course, $config, $output): array {
            $this->setUser($user);
            $widget = new block_widget((int)$course->id, (int)$user->id, $config, time());
            return array_column($widget->export_for_template($output)['focus']['sections'], 'name');
        };

        $listed = $names($student);
        $this->assertCount(3, $listed);
        $this->assertNotContains('Secret exam topics', $listed);
        $this->assertContains('Secret exam topics', $names($teacher));
        $this->assertContains('Secret exam topics', \block_spacedeck\local\insights::section_names((int)$course->id));
    }

    /**
     * On the Dashboard the widget adds up cards due in every course and lists the courses.
     *
     * @return void
     */
    public function test_dashboard_widget(): void {
        global $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $student = $this->getDataGenerator()->create_user();
        foreach (['Biology', 'Chemistry'] as $name) {
            $course = $this->getDataGenerator()->create_course(['fullname' => $name]);
            $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
            $generator->create_course_deck((int)$course->id);
            $card = $generator->create_card(['courseid' => $course->id]);
            $generator->create_state((int)$card->id, (int)$student->id, time() - 60);
        }
        $this->setUser($student);
        $data = (new block_widget(0, (int)$student->id, null, time()))->export_for_template($output);
        $this->assertTrue($data['isdashboard']);
        $this->assertSame(2, $data['due']);
        $this->assertEqualsCanonicalizing(['Biology', 'Chemistry'], array_column($data['courses'], 'name'));
        $html = $output->render_from_template('block_spacedeck/block_widget', $data);
        $this->assertStringContainsString('data-courseid="0"', $html);
    }

    /**
     * Names with special characters are escaped once.
     *
     * @return void
     */
    public function test_special_characters(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Speed & style', 'numsections' => 1]);
        $DB->set_field('course_sections', 'name', 'Q & A', ['course' => $course->id, 'section' => 1]);
        rebuild_course_cache((int)$course->id, true);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator->create_course_deck((int)$course->id);
        $sectionid = (int)$DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 1]);
        $card = $generator->create_card(['courseid' => $course->id, 'tags' => 'R & D', 'sectionid' => $sectionid]);
        $generator->create_state((int)$card->id, (int)$teacher->id, time() - 60);
        $this->setUser($teacher);
        $context = context_course::instance((int)$course->id);
        $PAGE->set_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $course->id]);
        $PAGE->set_context($context);
        $config = deck::course_config((int)$course->id);

        $page = new manage_page($context, $config, new moderation((int)$course->id, (int)$teacher->id), 'cards', 'all', 0);
        $row = $page->export_for_template($output);
        $html = $output->render_from_template('block_spacedeck/manage_deck', $row);
        $this->assertStringContainsString('R &amp; D', $html);
        $this->assertStringContainsString('Q &amp; A', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);

        $data = (new block_widget(0, (int)$teacher->id, null, time()))->export_for_template($output);
        $this->assertSame(['Speed & style'], array_column($data['courses'], 'name'));
    }

    /**
     * The headings of the card form exist.
     *
     * @return void
     */
    public function test_card_form_headings(): void {
        foreach (['addcard', 'editcard'] as $identifier) {
            $this->assertTrue(get_string_manager()->string_exists($identifier, 'block_spacedeck'));
        }
    }

    /**
     * A paused deck shows the notice instead of the player.
     *
     * @return void
     */
    public function test_frozen_widget(): void {
        global $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator->create_course_deck((int)$course->id, ['freezenow' => 1]);
        $this->setUser($student);
        $data = (new block_widget((int)$course->id, (int)$student->id, deck::course_config((int)$course->id), time()))
            ->export_for_template($output);
        $this->assertTrue($data['frozen']);
        $this->assertArrayNotHasKey('player', $data);
    }

    /**
     * Each tab of the deck page renders.
     *
     * @return void
     */
    public function test_manage_page_tabs(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator->create_course_deck((int)$course->id);
        $card = $generator->create_card([
            'courseid' => $course->id,
            'fronthtml' => '<p><b>Mitochondria</b></p>',
            'tags' => 'Cells',
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Ada', 'lastname' => 'Lane']);
        $DB->insert_record('block_spacedeck_flags', (object)[
            'cardid' => $card->id, 'userid' => $student->id, 'reason' => 'unclear', 'details' => 'Which organelle?',
            'resolved' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $this->setUser($teacher);
        $context = context_course::instance((int)$course->id);
        $PAGE->set_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $course->id]);
        $PAGE->set_context($context);
        $tabs = manage_page::tabs_for($context);
        $this->assertSame(['cards', 'reports', 'import', 'memory'], $tabs);

        foreach ($tabs as $tab) {
            $page = new manage_page(
                $context,
                deck::course_config((int)$course->id),
                new moderation((int)$course->id, (int)$teacher->id),
                $tab,
                'all',
                0
            );
            $html = $output->render_from_template('block_spacedeck/manage_deck', $page->export_for_template($output));
            $this->assertStringContainsString('data-region="spacedeck-manage"', $html);
            if ($tab === 'cards') {
                $this->assertStringContainsString('>Mitochondria<', $html);
            }
            if ($tab === 'reports') {
                $this->assertStringContainsString('Ada Lane', $html);
                $this->assertStringContainsString('Which organelle?', $html);
            }
        }
    }

    /**
     * The app view returns a template, its JavaScript and the course state.
     *
     * @return void
     */
    public function test_mobile_view(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator->create_course_deck((int)$course->id);
        $this->setUser($student);

        $result = mobile::mobile_block_view(['contextlevel' => 'course', 'instanceid' => $course->id]);
        $this->assertSame('main', $result['templates'][0]['id']);
        $this->assertStringContainsString('sdRate(1)', $result['templates'][0]['html']);
        $this->assertStringContainsString('block_spacedeck_submit_review', $result['javascript']);
        $this->assertSame('1', $result['otherdata']['available']);
        $this->assertSame((string)$course->id, $result['otherdata']['courseid']);
        $this->assertSame('0', $result['otherdata']['suggestions']);

        // The app has no page for suggestions, and says so where the deck takes them.
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $generator->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_COLLABORATIVE]);
        $result = mobile::mobile_block_view(['contextlevel' => 'course', 'instanceid' => $course->id]);
        $this->assertSame('1', $result['otherdata']['suggestions']);
        $this->assertStringContainsString('mobile_suggestions', $result['templates'][0]['html']);
    }

    /**
     * A long card with a sign such as "<" is shortened at its end, not at the sign.
     *
     * @return void
     */
    public function test_long_card_in_list(): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator->create_course_deck((int)$course->id);
        $generator->create_card(['courseid' => $course->id, 'fronthtml' => 'With p&lt;0.05 and ' . str_repeat('many words ', 30)]);
        $this->setUser($teacher);
        $context = context_course::instance((int)$course->id);
        $PAGE->set_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $course->id]);
        $config = deck::course_config((int)$course->id);
        $page = new manage_page($context, $config, new moderation((int)$course->id, (int)$teacher->id), 'cards', 'all', 0);
        $front = $page->export_for_template($PAGE->get_renderer('core'))['cards'][0]['front'];
        $this->assertStringStartsWith('With p<0.05 and many words many words', $front);
        $this->assertStringEndsWith('...', $front);
        $this->assertLessThanOrEqual(160, \core_text::strlen($front));
    }

    /**
     * With separate groups, a teacher of one group sees every report but only the names of the own group.
     *
     * @return void
     */
    public function test_reports_with_separate_groups(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $deckgen = $generator->get_plugin_generator('block_spacedeck');
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $deckgen->create_course_deck((int)$course->id);
        $card = $deckgen->create_card(['courseid' => $course->id]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $context = context_course::instance((int)$course->id);
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $groups = [
            'Ada' => $generator->create_group(['courseid' => $course->id]),
            'Bo' => $generator->create_group(['courseid' => $course->id]),
            'Cleo' => $generator->create_group(['courseid' => $course->id, 'participation' => 0]),
        ];
        foreach ($groups as $name => $group) {
            $learner = $generator->create_and_enrol($course, 'student', ['firstname' => $name, 'lastname' => 'Lane']);
            groups_add_member($group, $learner);
            $DB->insert_record('block_spacedeck_flags', (object)[
                'cardid' => $card->id, 'userid' => $learner->id, 'reason' => 'wrong', 'details' => '', 'resolved' => 0,
                'timecreated' => time(), 'timemodified' => time(),
            ]);
        }
        groups_add_member($groups['Ada'], $teacher);
        // The group of Cleo is only for messages.
        groups_add_member($groups['Cleo'], $teacher);
        $names = function () use ($course, $context, $teacher, $PAGE): array {
            $moderation = new moderation((int)$course->id, (int)$teacher->id);
            $page = new manage_page($context, deck::course_config((int)$course->id), $moderation, 'reports', 'all', 0);
            return array_column($page->export_for_template($PAGE->get_renderer('core'))['reports'], 'reporter');
        };
        $this->setUser($teacher);
        $PAGE->set_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $course->id]);
        $this->assertEqualsCanonicalizing(['Ada Lane', 'Bo Lane', 'Cleo Lane'], $names());

        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        $other = get_string('othergroup', 'block_spacedeck');
        $this->assertEqualsCanonicalizing(['Ada Lane', $other, $other], $names());
    }
}
