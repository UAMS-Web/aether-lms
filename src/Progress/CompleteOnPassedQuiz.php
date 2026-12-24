<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Progress;

use Statamic\Entries\Entry;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;

/**
 * Completes a lesson or topic for a learner when a passing attempt leaves every
 * live quiz it owns passed.
 *
 * A quiz owned by a course completes nothing. The pass threshold is the quiz's
 * own (`pass_percent`), applied when the attempt was scored; an attempt waiting
 * for review is never announced as passed, so it completes nothing until a review
 * settles it.
 */
final readonly class CompleteOnPassedQuiz
{
    /**
     * @param  Progress  $progress  Finds what the quiz's owner needs, and records it complete.
     */
    public function __construct(private Progress $progress) {}

    /**
     * Complete the passed quiz's lesson or topic, once all its quizzes are passed.
     *
     * @param  QuizPassed  $event  The passing attempt.
     */
    public function handle(QuizPassed $event): void
    {
        // Find the quiz's live lesson or topic and its course, when progress is tracked
        $quiz = QuizTaking::quiz($event->attempt->quiz_id);
        $step = $quiz instanceof Entry ? $this->progress->step(QuizTaking::ownerOf($quiz)) : null;
        if ($step === null) {
            return;
        }

        // Complete it once every quiz it owns is passed
        $userId = $event->attempt->user_id;
        if ($this->progress->passedEveryQuiz($userId, $step['entry'])) {
            $this->progress->complete($userId, $step['entry'], $step['course']);
        }
    }
}
