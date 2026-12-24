<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * A lesson or topic a learner has completed: a row of `lms_progress`.
 *
 * Written only through {@see LearnerRecords}.
 *
 * @property int $id The row id.
 * @property string $user_id The Statamic user id.
 * @property string $entry_id The lesson or topic entry id.
 * @property CarbonImmutable $completed_at When the learner completed it.
 */
#[Table(name: 'lms_progress')]
#[WithoutTimestamps]
final class Completion extends Model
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
            'completed_at' => 'immutable_datetime',
        ];
    }
}
