<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use UAMSWeb\Aether\Lms\Records\LearnerIds;

/**
 * Creates `lms_quiz_attempts`: one row per quiz submission.
 *
 * A learner may attempt a quiz any number of times, so nothing here is unique
 * beyond the row. The score and percentage are the ones `aether-form-settings`
 * computes, each kept to two decimal places: the points earned and the
 * percentage.
 */
return new class extends Migration
{
    /**
     * Create the table.
     */
    public function up(): void
    {
        Schema::create('lms_quiz_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 191)->collation(LearnerIds::collation());
            $table->string('quiz_id', 191)->collation(LearnerIds::collation());
            $table->decimal('score', 10, 2);
            $table->decimal('percentage', 6, 2);
            $table->boolean('passed');
            $table->boolean('pending_review');
            $table->dateTime('submitted_at');

            // A learner's attempts read by date, overall and per quiz
            $table->index(['user_id', 'submitted_at']);
            $table->index(['user_id', 'quiz_id', 'submitted_at']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('lms_quiz_attempts');
    }
};
