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

#[\PHPUnit\Framework\Attributes\CoversClass(insights::class)]
/**
 * Tests for exam readiness, study streaks and the class memory report.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\local\insights
 */
final class insights_test extends \advanced_testcase {
    /**
     * Readiness averages recall over every card of the deck, counting unseen cards as zero.
     *
     * @return void
     */
    public function test_readiness(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $generator->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_CURATED]);
        $config = deck::course_config((int)$course->id);
        $now = 1800000000;

        $this->assertSame(
            ['cards' => 0, 'studied' => 0, 'readiness' => 0.0],
            insights::readiness((int)$user->id, (int)$course->id, $config, $now)
        );

        $studied = $generator->create_card(['courseid' => $course->id]);
        $generator->create_card(['courseid' => $course->id]);
        $generator->create_card(['courseid' => $course->id, 'status' => deck::STATUS_HIDDEN]);
        $generator->create_card(['courseid' => $course->id, 'source' => deck::SOURCE_QUIZ, 'ownerid' => $user->id]);
        // Reviewed today with stability 4: recall is 1 now.
        $generator->create_state((int)$studied->id, (int)$user->id, $now + 4 * DAYSECS, $now);

        $result = insights::readiness((int)$user->id, (int)$course->id, $config, $now);
        $this->assertSame(2, $result['cards']);
        $this->assertSame(1, $result['studied']);
        $this->assertEqualsWithDelta(0.5, $result['readiness'], 0.0001);
    }

    /**
     * The streak counts days in a row up to today, or up to yesterday when today has no review yet.
     *
     * @return void
     */
    public function test_streak(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['timezone' => 'UTC']);
        $this->setUser($user);
        $course = $this->getDataGenerator()->create_course();
        $today = 1800000000 - (1800000000 % DAYSECS) + 12 * HOURSECS;
        $log = function (int $time) use ($DB, $user, $course): void {
            $DB->insert_record('block_spacedeck_logs', (object)[
                'userid' => $user->id, 'cardid' => 1, 'courseid' => $course->id, 'rating' => 3,
                'state' => 'review', 'timecreated' => $time,
            ]);
        };

        $this->assertSame(['days' => 0, 'today' => false], insights::streak((int)$user->id, [], $today));

        $log($today - DAYSECS);
        $log($today - 2 * DAYSECS);
        $log($today - 2 * DAYSECS + 60);
        $log($today - 4 * DAYSECS);
        $this->assertSame(['days' => 2, 'today' => false], insights::streak((int)$user->id, [], $today));

        $log($today);
        $this->assertSame(['days' => 3, 'today' => true], insights::streak((int)$user->id, [], $today));
        $this->assertSame(['days' => 0, 'today' => false], insights::streak((int)$user->id, [(int)$course->id + 1], $today));
    }

    /**
     * A review shortly after midnight counts for its own day, also after the clocks were changed.
     *
     * @return void
     */
    public function test_streak_across_clock_change(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['timezone' => 'Europe/Zurich']);
        $this->setUser($user);
        $zone = new \DateTimeZone('Europe/Zurich');
        // Summer time ended on 25 October 2026.
        foreach (['2026-10-23 00:20', '2026-10-24 23:50', '2026-10-25 02:30', '2026-10-26 00:10'] as $time) {
            $DB->insert_record('block_spacedeck_logs', (object)[
                'userid' => $user->id, 'cardid' => 1, 'courseid' => 2, 'rating' => 3, 'state' => 'review',
                'timecreated' => (new \DateTimeImmutable($time, $zone))->getTimestamp(),
            ]);
        }
        $now = (new \DateTimeImmutable('2026-10-26 18:00', $zone))->getTimestamp();
        $this->assertSame(['days' => 4, 'today' => true], insights::streak((int)$user->id, [], $now));
    }

    /**
     * The class report ranks topics by mean stability and leaves out topics with too few learners.
     *
     * @return void
     */
    public function test_class_memory(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('block_spacedeck');
        $course = $this->getDataGenerator()->create_course();
        $generator->create_course_deck((int)$course->id, ['deckmode' => deck::MODE_CURATED]);
        $config = deck::course_config((int)$course->id);
        $users = [];
        for ($i = 0; $i < insights::MIN_LEARNERS; $i++) {
            $users[] = (int)$this->getDataGenerator()->create_user()->id;
        }
        $cells = $generator->create_card(['courseid' => $course->id, 'tags' => 'Cells, Energy']);
        $energy = $generator->create_card(['courseid' => $course->id, 'tags' => 'energy']);
        $rare = $generator->create_card(['courseid' => $course->id, 'tags' => 'Rare']);
        foreach ($users as $index => $userid) {
            $state = $generator->create_state((int)$cells->id, $userid, time());
            $DB->update_record('block_spacedeck_state', (object)['id' => $state->id, 'stability' => 30, 'reps' => 4]);
            $state = $generator->create_state((int)$energy->id, $userid, time());
            $DB->update_record('block_spacedeck_state', (object)['id' => $state->id, 'stability' => 0.5, 'lapses' => 1]);
            if ($index === 0) {
                $generator->create_state((int)$rare->id, $userid, time());
            }
        }

        $topics = insights::class_memory((int)$course->id, $config);
        $this->assertSame(['Energy', 'Cells'], array_column($topics, 'name'));
        $this->assertSame(2, $topics[0]->cards);
        $this->assertSame(insights::MIN_LEARNERS, $topics[0]->learners);
        $this->assertEqualsWithDelta(15.3, $topics[0]->stability, 0.05);
        $this->assertSame(insights::heat_level(30.0), $topics[1]->level);
        $this->assertSame(0, insights::heat_level(0.5));
        $this->assertSame(4, insights::heat_level(90.0));
    }

    /**
     * Days until the exam follow the calendar of the learner, also when the clocks change on the way.
     *
     * @dataProvider days_until_provider
     * @param string $timezone Time zone of the learner.
     * @param string $now Local time of the learner.
     * @param string $exam Time of the exam.
     * @param int $days Expected days.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('days_until_provider')]
    public function test_days_until(string $timezone, string $now, string $exam, int $days): void {
        $this->resetAfterTest();
        $this->setTimezone($timezone);
        $at = fn(string $time): int => (new \DateTimeImmutable($time, new \DateTimeZone($timezone)))->getTimestamp();
        $this->assertSame($days, insights::days_until($at($exam), $at($now)));
    }

    /**
     * Exams around the change of the clocks.
     *
     * @return array<string, array>
     */
    public static function days_until_provider(): array {
        return [
            'clocks go back, just after midnight' => ['Europe/Zurich', '2026-10-23 00:30', '2026-10-26 00:00', 3],
            'clocks go forward, late in the evening' => ['Europe/Zurich', '2026-03-28 23:30', '2026-03-30 00:00', 2],
            'an ordinary week' => ['Europe/Zurich', '2026-05-04 09:00', '2026-05-11 00:00', 7],
            'later on the same day' => ['America/New_York', '2026-05-10 09:00', '2026-05-10 18:00', 1],
        ];
    }
}
