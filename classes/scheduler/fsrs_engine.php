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

use coding_exception;
use stdClass;

/**
 * FSRS-5 memory model and scheduler.
 *
 * Pure calculation: no database or page access. A memory state is a plain object with the fields of
 * block_spacedeck_state (difficulty, stability, retrievability, reps, lapses, state, lastreview, nextdue).
 * Follows the reference FSRS-5 scheduler with one learning step of one minute and one relearning step of ten
 * minutes, without interval fuzz, so the same review always gives the same schedule.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fsrs_engine {
    /** @var int The learner did not remember the card. */
    public const RATING_AGAIN = 1;

    /** @var int The learner remembered the card with serious difficulty. */
    public const RATING_HARD = 2;

    /** @var int The learner remembered the card after some thought. */
    public const RATING_GOOD = 3;

    /** @var int The learner remembered the card at once. */
    public const RATING_EASY = 4;

    /** @var string Card never studied. */
    public const STATE_NEW = 'new';

    /** @var string Card met for the first time and still inside its learning step. */
    public const STATE_LEARNING = 'learning';

    /** @var string Card on a schedule of days. */
    public const STATE_REVIEW = 'review';

    /** @var string Card forgotten during review and inside its relearning step. */
    public const STATE_RELEARNING = 'relearning';

    /** @var float[] FSRS-5 default weights w0 to w18. */
    public const DEFAULT_WEIGHTS = [
        0.40255, 1.18385, 3.173, 15.69105, 7.1949, 0.5345, 1.4604, 0.0046, 1.54575, 0.1192,
        1.01925, 1.9395, 0.11, 0.29605, 2.2698, 0.2315, 2.9898, 0.51655, 0.6621,
    ];

    /** @var float Exponent of the forgetting curve. */
    public const DECAY = -0.5;

    /** @var float Forgetting curve factor, 19/81, so that R is 90% when the elapsed time equals the stability. */
    public const FACTOR = 19 / 81;

    /** @var int Seconds in a day. */
    public const DAY = 86400;

    /** @var int Learning step for new cards, in seconds. */
    public const LEARNING_STEP = 60;

    /** @var int Relearning step for forgotten cards, in seconds. */
    public const RELEARNING_STEP = 600;

    /** @var int Reviews are brought forward so cards are fresh this long before the exam, in seconds. */
    public const EXAM_MARGIN = 2 * self::DAY;

    /** @var float Lowest stability, in days. */
    private const MIN_STABILITY = 0.1;

    /** @var float[] Weights in use. */
    private array $w;

    /** @var float Target retention between 0.70 and 0.99. */
    private float $retention;

    /** @var int Longest interval, in days. */
    private int $maxinterval;

    /**
     * Create a scheduler.
     *
     * @param float $retention Target probability of recall when a card comes back, kept between 0.70 and 0.99.
     * @param float[]|null $weights Nineteen FSRS-5 weights, or null for the defaults.
     * @param int $maxinterval Longest interval in days.
     * @throws coding_exception When the weights are not nineteen numbers.
     */
    public function __construct(float $retention = 0.90, ?array $weights = null, int $maxinterval = 36500) {
        $weights = $weights ?? self::DEFAULT_WEIGHTS;
        if (count($weights) !== 19) {
            throw new coding_exception('FSRS-5 needs exactly 19 weights.');
        }
        $this->w = array_map('floatval', array_values($weights));
        $this->retention = min(0.99, max(0.70, $retention));
        $this->maxinterval = max(1, $maxinterval);
    }

    /**
     * Target retention in use.
     *
     * @return float
     */
    public function get_retention(): float {
        return $this->retention;
    }

    /**
     * Probability of recall after some days.
     *
     * @param float $elapseddays Days since the last review.
     * @param float $stability Stability in days.
     * @return float Between 0 and 1.
     */
    public function retrievability(float $elapseddays, float $stability): float {
        if ($stability <= 0) {
            return 0.0;
        }
        return (1 + self::FACTOR * max(0.0, $elapseddays) / $stability) ** self::DECAY;
    }

    /**
     * Probability of recall of a stored state at a given time.
     *
     * @param stdClass $state Memory state.
     * @param int $now Time to evaluate.
     * @return float Between 0 and 1. Zero for cards never studied.
     */
    public function current_retrievability(stdClass $state, int $now): float {
        if (($state->state ?? self::STATE_NEW) === self::STATE_NEW || empty($state->lastreview)) {
            return 0.0;
        }
        return $this->retrievability(self::whole_days((int)$state->lastreview, $now), (float)$state->stability);
    }

    /**
     * Interval in whole days after which recall drops to the target retention.
     *
     * @param float $stability Stability in days.
     * @return int Between 1 and the longest interval.
     */
    public function next_interval(float $stability): int {
        $interval = $stability / self::FACTOR * ($this->retention ** (1 / self::DECAY) - 1);
        return (int)min($this->maxinterval, max(1, round($interval)));
    }

    /**
     * Stability after the first rating.
     *
     * @param int $rating Rating 1 to 4.
     * @return float
     */
    public function initial_stability(int $rating): float {
        return max(self::MIN_STABILITY, $this->w[$rating - 1]);
    }

    /**
     * Difficulty after the first rating.
     *
     * @param int $rating Rating 1 to 4.
     * @return float Between 1 and 10.
     */
    public function initial_difficulty(int $rating): float {
        return self::clamp_difficulty($this->raw_initial_difficulty($rating));
    }

    /**
     * Difficulty after a later rating, with linear damping and mean reversion towards the Easy start value.
     *
     * @param float $difficulty Current difficulty.
     * @param int $rating Rating 1 to 4.
     * @return float Between 1 and 10.
     */
    public function next_difficulty(float $difficulty, int $rating): float {
        $delta = -$this->w[6] * ($rating - 3);
        $damped = $difficulty + (10.0 - $difficulty) * $delta / 9.0;
        $reverted = $this->w[7] * $this->raw_initial_difficulty(self::RATING_EASY) + (1 - $this->w[7]) * $damped;
        return self::clamp_difficulty($reverted);
    }

    /**
     * Stability after a successful recall on a later day.
     *
     * @param float $difficulty Difficulty before the review.
     * @param float $stability Stability before the review.
     * @param float $retrievability Recall probability at the review.
     * @param int $rating Rating 2 to 4.
     * @return float
     */
    public function next_recall_stability(float $difficulty, float $stability, float $retrievability, int $rating): float {
        $hardpenalty = $rating === self::RATING_HARD ? $this->w[15] : 1.0;
        $easybonus = $rating === self::RATING_EASY ? $this->w[16] : 1.0;
        $growth = exp($this->w[8]) * (11 - $difficulty) * ($stability ** -$this->w[9])
            * (exp((1 - $retrievability) * $this->w[10]) - 1) * $hardpenalty * $easybonus;
        return $stability * ($growth + 1);
    }

    /**
     * Stability after a lapse on a later day.
     *
     * @param float $difficulty Difficulty before the review.
     * @param float $stability Stability before the review.
     * @param float $retrievability Recall probability at the review.
     * @return float Never above the stability before the lapse.
     */
    public function next_forget_stability(float $difficulty, float $stability, float $retrievability): float {
        $longterm = $this->w[11] * ($difficulty ** -$this->w[12]) * ((($stability + 1) ** $this->w[13]) - 1)
            * exp((1 - $retrievability) * $this->w[14]);
        $shortterm = $stability / exp($this->w[17] * $this->w[18]);
        return max(self::MIN_STABILITY, min($longterm, $shortterm));
    }

    /**
     * Stability after a second review on the same day.
     *
     * @param float $stability Stability before the review.
     * @param int $rating Rating 1 to 4.
     * @return float
     */
    public function next_short_term_stability(float $stability, int $rating): float {
        return max(self::MIN_STABILITY, $stability * exp($this->w[17] * ($rating - 3 + $this->w[18])));
    }

    /**
     * Apply one rating to a memory state.
     *
     * The returned object holds the new state fields plus elapseddays (days since the previous review, 0 for a new
     * card), scheduleddays (days until the next review) and the rating.
     *
     * @param stdClass|null $state Current memory state, or null for a card never studied.
     * @param int $rating Rating 1 to 4.
     * @param int $now Time of the review.
     * @param int $examdate Exam time for exam date compression, or 0 for none.
     * @return stdClass
     * @throws coding_exception When the rating is not 1 to 4.
     */
    public function review(?stdClass $state, int $rating, int $now, int $examdate = 0): stdClass {
        if ($rating < self::RATING_AGAIN || $rating > self::RATING_EASY) {
            throw new coding_exception('A rating must be 1 (Again) to 4 (Easy).');
        }
        $current = self::normalise($state);
        $isnew = $current->state === self::STATE_NEW || $current->stability <= 0;
        $elapsed = $isnew ? 0.0 : max(0.0, ($now - $current->lastreview) / self::DAY);
        $wholedays = $isnew ? 0 : self::whole_days($current->lastreview, $now);
        $recall = $isnew ? 0.0 : $this->retrievability($wholedays, $current->stability);

        $next = clone $current;
        $next->reps = $current->reps + 1;
        $next->retrievability = $recall;
        $next->lastreview = $now;

        if ($isnew) {
            $next->stability = $this->initial_stability($rating);
            $next->difficulty = $this->initial_difficulty($rating);
        } else {
            $next->difficulty = $this->next_difficulty($current->difficulty, $rating);
            if ($wholedays < 1) {
                $next->stability = $this->next_short_term_stability($current->stability, $rating);
            } else if ($rating === self::RATING_AGAIN) {
                $next->stability = $this->next_forget_stability($current->difficulty, $current->stability, $recall);
            } else {
                $next->stability = $this->next_recall_stability($current->difficulty, $current->stability, $recall, $rating);
            }
        }

        $step = $this->step_after($current->state, $rating, $isnew);
        if ($step !== null) {
            $next->state = $current->state === self::STATE_REVIEW || $current->state === self::STATE_RELEARNING
                ? self::STATE_RELEARNING : self::STATE_LEARNING;
            $next->nextdue = $now + $step;
        } else {
            $next->state = self::STATE_REVIEW;
            $due = $now + $this->next_interval($next->stability) * self::DAY;
            $next->nextdue = $this->compress_for_exam($now, $due, $next->stability, $examdate);
        }
        if ($current->state === self::STATE_REVIEW && $rating === self::RATING_AGAIN) {
            $next->lapses = $current->lapses + 1;
        }

        $next->rating = $rating;
        $next->elapseddays = round($elapsed, 4);
        $next->scheduleddays = round(($next->nextdue - $now) / self::DAY, 4);
        return $next;
    }

    /**
     * Outcome of each rating, for showing the next interval on the rating buttons.
     *
     * @param stdClass|null $state Current memory state, or null for a card never studied.
     * @param int $now Time of the review.
     * @param int $examdate Exam time, or 0 for none.
     * @return array<int, stdClass> Results of {@see review()} keyed by rating.
     */
    public function preview(?stdClass $state, int $now, int $examdate = 0): array {
        $outcomes = [];
        for ($rating = self::RATING_AGAIN; $rating <= self::RATING_EASY; $rating++) {
            $outcomes[$rating] = $this->review($state, $rating, $now, $examdate);
        }
        return $outcomes;
    }

    /**
     * Bring a review forward so the card is fresh before the exam.
     *
     * When the planned review falls inside the last two days before the exam and the learner would be below the
     * target retention on exam day without it, the review moves to two days before the exam. Reviews that keep the
     * card above the target through the exam, and reviews made inside the last two days, are left as they are.
     *
     * @param int $now Time of the review.
     * @param int $due Planned next review.
     * @param float $stability Stability after the review, in days.
     * @param int $examdate Exam time, or 0 for none.
     * @return int Next review time.
     */
    public function compress_for_exam(int $now, int $due, float $stability, int $examdate): int {
        if ($examdate <= 0) {
            return $due;
        }
        $deadline = $examdate - self::EXAM_MARGIN;
        if ($deadline <= $now || $due <= $deadline) {
            return $due;
        }
        if ($this->retrievability(($examdate - $now) / self::DAY, $stability) >= $this->retention) {
            return $due;
        }
        return $deadline;
    }

    /**
     * Learning or relearning step in seconds after a rating, or null when the card moves to a schedule of days.
     *
     * @param string $state State before the rating.
     * @param int $rating Rating 1 to 4.
     * @param bool $isnew Whether the card is studied for the first time.
     * @return int|null
     */
    private function step_after(string $state, int $rating, bool $isnew): ?int {
        if ($isnew || $state === self::STATE_LEARNING) {
            return match ($rating) {
                self::RATING_AGAIN => self::LEARNING_STEP,
                self::RATING_HARD => (int)round(self::LEARNING_STEP * 1.5),
                default => null,
            };
        }
        if ($state === self::STATE_RELEARNING) {
            return match ($rating) {
                self::RATING_AGAIN => self::RELEARNING_STEP,
                self::RATING_HARD => (int)round(self::RELEARNING_STEP * 1.5),
                default => null,
            };
        }
        return $rating === self::RATING_AGAIN ? self::RELEARNING_STEP : null;
    }

    /**
     * Difficulty formula before clamping, also used as the mean reversion target.
     *
     * @param int $rating Rating 1 to 4.
     * @return float
     */
    private function raw_initial_difficulty(int $rating): float {
        return $this->w[4] - exp($this->w[5] * ($rating - 1)) + 1;
    }

    /**
     * Keep a difficulty between 1 and 10.
     *
     * @param float $difficulty Raw value.
     * @return float
     */
    private static function clamp_difficulty(float $difficulty): float {
        return min(10.0, max(1.0, $difficulty));
    }

    /**
     * Whole days between two times, rounded down.
     *
     * @param int $from Earlier time.
     * @param int $to Later time.
     * @return int
     */
    private static function whole_days(int $from, int $to): int {
        return max(0, intdiv($to - $from, self::DAY));
    }

    /**
     * Memory state with every field present and cast, from a database row or null.
     *
     * @param stdClass|null $state Stored state.
     * @return stdClass
     */
    private static function normalise(?stdClass $state): stdClass {
        $known = [self::STATE_NEW, self::STATE_LEARNING, self::STATE_REVIEW, self::STATE_RELEARNING];
        $raw = (string)($state->state ?? self::STATE_NEW);
        return (object)[
            'difficulty' => (float)($state->difficulty ?? 0),
            'stability' => (float)($state->stability ?? 0),
            'retrievability' => (float)($state->retrievability ?? 0),
            'reps' => (int)($state->reps ?? 0),
            'lapses' => (int)($state->lapses ?? 0),
            'state' => in_array($raw, $known, true) ? $raw : self::STATE_NEW,
            'lastreview' => (int)($state->lastreview ?? 0),
            'nextdue' => (int)($state->nextdue ?? 0),
        ];
    }
}
