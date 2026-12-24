<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Events;

use UAMSWeb\Aether\Lms\Records\Completion;

/**
 * A learner completed a lesson or topic for the first time.
 *
 * Fired by `LearnerRecords` once, when the row is written; repeating the action
 * fires nothing.
 */
final readonly class LessonCompleted
{
    /**
     * @param  Completion  $completion  The row the action wrote.
     */
    public function __construct(public Completion $completion) {}
}
