<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `reviewed_at` and `reviewed_by` to `lms_quiz_attempts`: when a person
 * recorded the mark of an attempt that was pending review, and who.
 *
 * Nullable, because an attempt no one reviewed has neither.
 */
return new class extends Migration
{
    /**
     * Add the columns.
     */
    public function up(): void
    {
        Schema::table('lms_quiz_attempts', function (Blueprint $table): void {
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by')->nullable();
        });
    }

    /**
     * Drop the columns.
     */
    public function down(): void
    {
        Schema::table('lms_quiz_attempts', function (Blueprint $table): void {
            $table->dropColumn(['reviewed_at', 'reviewed_by']);
        });
    }
};
