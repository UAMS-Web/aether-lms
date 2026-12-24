<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `by_group` to `lms_enrollments`: whether the row was written because the
 * learner belongs to one of the course's user groups.
 *
 * Such a row lets the learner in only while they stay in one of those groups,
 * so removing them from the group ends their access and keeps their progress.
 * A row written before the column existed came from the learner enrolling
 * themselves, so it defaults to false.
 */
return new class extends Migration
{
    /**
     * Add the column.
     */
    public function up(): void
    {
        Schema::table('lms_enrollments', function (Blueprint $table): void {
            $table->boolean('by_group')->default(false)->after('completed_at');
        });
    }

    /**
     * Drop the column.
     */
    public function down(): void
    {
        Schema::table('lms_enrollments', function (Blueprint $table): void {
            $table->dropColumn('by_group');
        });
    }
};
