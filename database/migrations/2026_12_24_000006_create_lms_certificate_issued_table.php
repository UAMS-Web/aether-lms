<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use UAMSWeb\Aether\Lms\Records\LearnerIds;

/**
 * Creates `lms_certificate_issued`: one row per learner per course whose
 * completion issued a certificate.
 *
 * The row keeps what the certificate says (the learner's name, the course title
 * and the completion date) as it was when it was issued, the verification code a
 * reader checks it by, and where its PDF is stored once rendered. The learner
 * and course pair is unique, so a completion announced twice issues one
 * certificate, and so is the code.
 */
return new class extends Migration
{
    /**
     * Create the table.
     */
    public function up(): void
    {
        Schema::create('lms_certificate_issued', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 191)->collation(LearnerIds::collation());
            $table->string('course_id', 191)->collation(LearnerIds::collation());
            $table->string('template_id', 191)->collation(LearnerIds::collation());
            $table->string('code', 32)->collation(LearnerIds::collation());
            $table->string('learner_name');
            $table->string('course_title');
            $table->dateTime('completed_at');
            $table->dateTime('issued_at');
            $table->string('path')->nullable();

            // One certificate per learner per course, found by its code, and a learner's certificates read by date
            $table->unique(['user_id', 'course_id']);
            $table->unique('code');
            $table->index(['user_id', 'issued_at']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('lms_certificate_issued');
    }
};
