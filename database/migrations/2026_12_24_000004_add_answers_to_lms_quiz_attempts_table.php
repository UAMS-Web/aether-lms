<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `answers` to `lms_quiz_attempts`: what the learner submitted, keyed by
 * question, so a free-text answer is kept for the person who reviews it.
 *
 * Nullable, because an attempt recorded before the column existed has none.
 */
return new class extends Migration
{
    /**
     * Add the column.
     */
    public function up(): void
    {
        Schema::table('lms_quiz_attempts', function (Blueprint $table): void {
            $table->json('answers')->nullable()->after('pending_review');
        });
    }

    /**
     * Drop the column.
     */
    public function down(): void
    {
        Schema::table('lms_quiz_attempts', function (Blueprint $table): void {
            $table->dropColumn('answers');
        });
    }
};
