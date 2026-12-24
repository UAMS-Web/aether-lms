<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Events;

use UAMSWeb\Aether\Lms\Records\QuizAttempt;

/**
 * A learner submitted a quiz attempt that passed and waits on no review.
 *
 * Fired by `LearnerRecords` for each such attempt, so a learner who passes the
 * same quiz twice fires it twice.
 */
final readonly class QuizPassed
{
    /**
     * @param  QuizAttempt  $attempt  The attempt that passed.
     */
    public function __construct(public QuizAttempt $attempt) {}
}
