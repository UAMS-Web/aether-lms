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
 * @property float $score The points earned, to two decimal places.
 * @property float $percentage The percentage score, to two decimal places.
 * @property bool $passed Whether the attempt met the pass threshold.
 * @property bool $pending_review Whether an answer waits for a person to grade it.
 * @property ?array<string, mixed> $answers What the learner submitted, keyed by question, or null for an attempt recorded without them.
 * @property CarbonImmutable $submitted_at When the learner submitted it.
 * @property ?CarbonImmutable $reviewed_at When a person recorded the mark of an attempt that was pending review, or null.
 * @property ?string $reviewed_by The id of the user who recorded that mark, or null.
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
            'answers' => 'array',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }
}
