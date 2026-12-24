<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * One submission of a quiz by a learner: a row of `lms_quiz_attempts`.
 *
 * Written only through {@see LearnerRecords}.
 *
 * @property int $id The row id.
 * @property string $user_id The Statamic user id.
 * @property string $quiz_id The quiz entry id.
 * @property float $score The points earned.
 * @property float $percentage The unrounded percentage the pass threshold is compared against.
 * @property bool $passed Whether the attempt met the pass threshold.
 * @property bool $pending_review Whether an answer waits for a person to grade it.
 * @property CarbonImmutable $submitted_at When the learner submitted it.
 */
#[Table(name: 'lms_quiz_attempts')]
#[WithoutTimestamps]
final class QuizAttempt extends Model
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
            'score' => 'float',
            'percentage' => 'float',
            'passed' => 'boolean',
            'pending_review' => 'boolean',
            'submitted_at' => 'immutable_datetime',
        ];
    }
}
