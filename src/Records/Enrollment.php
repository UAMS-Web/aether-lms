<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * A learner's enrollment in a course: a row of `lms_enrollments`.
 *
 * Written only through {@see LearnerRecords}.
 *
 * @property int $id The row id.
 * @property string $user_id The Statamic user id.
 * @property string $course_id The course entry id.
 * @property CarbonImmutable $enrolled_at When the learner enrolled.
 * @property ?CarbonImmutable $completed_at When the learner completed the course, or null.
 * @property bool $by_group Whether the row was written because the learner belongs to one of the course's user groups.
 */
#[Table(name: 'lms_enrollments')]
#[WithoutTimestamps]
final class Enrollment extends Model
{
    /**
     * The attribute casts.
     *
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'by_group' => 'boolean',
        ];
    }
}
