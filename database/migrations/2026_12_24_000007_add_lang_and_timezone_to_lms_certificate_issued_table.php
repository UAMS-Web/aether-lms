<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `lang` and `timezone` to `lms_certificate_issued`: the language and the
 * timezone a certificate's completion date is printed in, kept from when it was
 * issued (UAMS-Web/aether-lms#58).
 *
 * Both are nullable: a certificate issued before them keeps printing as it did,
 * in the application's timezone and its course's site language.
 */
return new class extends Migration
{
    /**
     * Add the columns.
     */
    public function up(): void
    {
        Schema::table('lms_certificate_issued', function (Blueprint $table): void {
            $table->string('lang', 35)->nullable();
            $table->string('timezone', 64)->nullable();
        });
    }

    /**
     * Drop the columns.
     */
    public function down(): void
    {
        Schema::table('lms_certificate_issued', function (Blueprint $table): void {
            $table->dropColumn(['lang', 'timezone']);
        });
    }
};
