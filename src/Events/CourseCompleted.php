<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Events;

use UAMSWeb\Aether\Lms\Records\Enrollment;

/**
 * A learner completed a course for the first time.
 *
 * Fired by `LearnerRecords` once, when the enrollment's completion date is set;
 * completing the course again fires nothing.
 */
final readonly class CourseCompleted
{
    /**
     * @param  Enrollment  $enrollment  The enrollment just completed.
     */
    public function __construct(public Enrollment $enrollment) {}
}
