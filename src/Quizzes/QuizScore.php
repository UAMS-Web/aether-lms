<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use UAMSWeb\Aether\Forms\Settings\Scoring\Quiz\QuizResults;

/**
 * One set of answers to a quiz, scored.
 *
 * The score covers the auto-scored (choice) questions only. A quiz holding a
 * free-text question is pending review: its free-text answers need a person to
 * grade them, so {@see self::status()} reports it pending rather than passed or
 * failed. Recording that review is not part of scoring; a later ticket records
 * attempts and their review.
 */
final readonly class QuizScore
{
    /**
     * @param  float  $score  The points earned on the auto-scored questions.
     * @param  float  $maxScore  The points those questions can earn.
     * @param  float  $percent  The percentage of those points, unrounded.
     * @param  string  $grade  The letter grade the percentage meets, or empty when the quiz sets none or none is met.
     * @param  bool  $passed  Whether the percentage meets the quiz's pass mark.
     * @param  bool  $pendingReview  Whether the quiz holds a free-text question, whose answer a person must grade.
     * @param  QuizResults  $results  The aether-form-settings scorer's own result, question by question.
     */
    public function __construct(
        public float $score,
        public float $maxScore,
        public float $percent,
        public string $grade,
        public bool $passed,
        public bool $pendingReview,
        public QuizResults $results,
    ) {}

    /**
     * The outcome to report.
     *
     * @return 'passed'|'failed'|'pending' `pending` while a free-text answer waits for review, else whether the pass mark was met.
     */
    public function status(): string
    {
        if ($this->pendingReview) {
            return 'pending';
        }

        return $this->passed ? 'passed' : 'failed';
    }
}
