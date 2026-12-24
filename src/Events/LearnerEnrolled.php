<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Events;

use UAMSWeb\Aether\Lms\Records\Enrollment;

/**
 * A learner enrolled in a course for the first time.
 *
 * Fired by `LearnerRecords` once, when the row is written; repeating the action
 * fires nothing.
 */
final readonly class LearnerEnrolled
{
    /**
     * @param  Enrollment  $enrollment  The row the action wrote.
     */
    public function __construct(public Enrollment $enrollment) {}
}
