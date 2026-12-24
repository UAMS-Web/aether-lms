<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use UAMSWeb\Aether\Lms\Records\LearnerIds;

/**
 * Creates `lms_progress`: one row per lesson or topic a learner has completed.
 *
 * The user and the lesson or topic entry are stored by their Statamic ids. The
 * pair is unique, so completing the same lesson twice leaves one row.
 */
return new class extends Migration
{
    /**
     * Create the table.
     */
    public function up(): void
    {
        Schema::create('lms_progress', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 191)->collation(LearnerIds::collation());
            $table->string('entry_id', 191)->collation(LearnerIds::collation());
            $table->dateTime('completed_at');

            // One completion per learner per lesson or topic, and a learner's completions read by date
            $table->unique(['user_id', 'entry_id']);
            $table->index(['user_id', 'completed_at']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('lms_progress');
    }
};
