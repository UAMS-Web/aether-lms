<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `lms_enrollments`: one row per learner per course, holding when the
 * learner enrolled and when they completed it.
 *
 * The user and course are stored by their Statamic ids, as strings, because a
 * site's users may live in files and carry string ids. The pair is unique, so
 * enrolling twice leaves one row.
 */
return new class extends Migration
{
    /**
     * Create the table.
     */
    public function up(): void
    {
        Schema::create('lms_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 191);
            $table->string('course_id', 191);
            $table->timestamp('enrolled_at');
            $table->timestamp('completed_at')->nullable();

            // One enrollment per learner per course, and a learner's enrollments read by date
            $table->unique(['user_id', 'course_id']);
            $table->index(['user_id', 'enrolled_at']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('lms_enrollments');
    }
};
