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

namespace block_spacedeck\scheduler;

#[\PHPUnit\Framework\Attributes\CoversClass(fsrs_engine::class)]
/**
 * Unit tests for the FSRS-5 engine.
 *
 * Expected values come from the reference FSRS-5 scheduler with one learning step of one minute, one relearning step
 * of ten minutes, no fuzz and 90% target retention.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_spacedeck\scheduler\fsrs_engine
 */
final class fsrs_engine_test extends \basic_testcase {
    /** @var int Fixed review start time. */
    private const START = 1767225600;

    /**
     * A sequence of ratings gives the reference stability, difficulty, state and interval after each review.
     *
     * @return void
     */
    public function test_review_sequence_matches_reference(): void {
        $expected = [
            [3, 'review', 3.1730, 5.2824, 259200],
            [3, 'review', 10.7389, 5.2730, 950400],
            [1, 'relearning', 2.1858, 6.7906, 600],
            [3, 'review', 3.0771, 6.7742, 259200],
            [4, 'review', 19.8072, 6.2368, 1728000],
            [2, 'review', 27.5766, 6.8308, 2419200],
            [3, 'review', 67.0898, 6.8142, 5788800],
        ];
        $engine = new fsrs_engine(0.90);
        $now = self::START;
        $state = null;
        foreach ($expected as $i => [$rating, $statename, $stability, $difficulty, $interval]) {
            $state = $engine->review($state, $rating, $now);
            $this->assertSame($statename, $state->state, "Review $i state");
            $this->assertEqualsWithDelta($stability, $state->stability, 0.0001, "Review $i stability");
            $this->assertEqualsWithDelta($difficulty, $state->difficulty, 0.0001, "Review $i difficulty");
            $this->assertSame($interval, $state->nextdue - $now, "Review $i interval");
            $this->assertSame($i + 1, $state->reps);
            $now = $state->nextdue;
        }
        $this->assertSame(1, $state->lapses);
    }

    /**
     * New cards rated Again or Hard stay in the one minute learning step.
     *
     * @return void
     */
    public function test_learning_steps(): void {
        $engine = new fsrs_engine();
        $again = $engine->review(null, fsrs_engine::RATING_AGAIN, self::START);
        $this->assertSame(fsrs_engine::STATE_LEARNING, $again->state);
        $this->assertSame(self::START + 60, $again->nextdue);
        $this->assertSame(0, $again->lapses);

        $hard = $engine->review(null, fsrs_engine::RATING_HARD, self::START);
        $this->assertSame(self::START + 90, $hard->nextdue);

        $good = $engine->review($again, fsrs_engine::RATING_GOOD, $again->nextdue);
        $this->assertSame(fsrs_engine::STATE_REVIEW, $good->state);
        $this->assertGreaterThanOrEqual($again->nextdue + fsrs_engine::DAY, $good->nextdue);
    }

    /**
     * Recall probability is 90% when the elapsed days equal the stability, and the interval honours the target.
     *
     * @return void
     */
    public function test_retrievability_and_interval(): void {
        $engine = new fsrs_engine(0.90);
        $this->assertEqualsWithDelta(0.9, $engine->retrievability(10, 10), 0.000001);
        $this->assertSame(10, $engine->next_interval(10));
        $this->assertSame(1, $engine->next_interval(0.2));

        $strict = new fsrs_engine(0.95);
        $this->assertLessThan(10, $strict->next_interval(10));
        $this->assertSame(0.99, (new fsrs_engine(1.5))->get_retention());
    }

    /**
     * Reviews that would leave a card below the target on exam day move to two days before the exam.
     *
     * @return void
     */
    public function test_exam_compression(): void {
        $engine = new fsrs_engine(0.90);
        $day = fsrs_engine::DAY;

        // Good on a new card: three days. Exam in four days, so the review moves to two days before the exam.
        $compressed = $engine->review(null, fsrs_engine::RATING_GOOD, self::START, self::START + 4 * $day);
        $this->assertSame(self::START + 2 * $day, $compressed->nextdue);
        $this->assertEqualsWithDelta(2.0, $compressed->scheduleddays, 0.0001);

        // Exam in five days: the review in three days already comes before the last two days.
        $kept = $engine->review(null, fsrs_engine::RATING_GOOD, self::START, self::START + 5 * $day);
        $this->assertSame(self::START + 3 * $day, $kept->nextdue);

        // Easy on a new card stays above the target through an exam in ten days.
        $easy = $engine->review(null, fsrs_engine::RATING_EASY, self::START, self::START + 10 * $day);
        $this->assertSame(self::START + 16 * $day, $easy->nextdue);

        // Inside the last two days nothing moves.
        $late = $engine->review(null, fsrs_engine::RATING_GOOD, self::START, self::START + $day);
        $this->assertSame(self::START + 3 * $day, $late->nextdue);
    }

    /**
     * Ratings outside 1 to 4 are refused.
     *
     * @return void
     */
    public function test_invalid_rating(): void {
        $this->expectException(\coding_exception::class);
        (new fsrs_engine())->review(null, 5, self::START);
    }

    /**
     * Preview gives one outcome per rating, with longer intervals for better ratings.
     *
     * @return void
     */
    public function test_preview(): void {
        $engine = new fsrs_engine();
        $state = $engine->review(null, fsrs_engine::RATING_GOOD, self::START);
        $outcomes = $engine->preview($state, $state->nextdue);
        $this->assertSame([1, 2, 3, 4], array_keys($outcomes));
        $this->assertLessThan($outcomes[2]->nextdue, $outcomes[1]->nextdue);
        $this->assertLessThan($outcomes[3]->nextdue, $outcomes[2]->nextdue);
        $this->assertLessThan($outcomes[4]->nextdue, $outcomes[3]->nextdue);
    }
}
