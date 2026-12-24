<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\Lms\Enrollment\EnrollController;

// Statamic serves these under its action prefix and the add-on's slug, in the `web` middleware group, which checks the CSRF token
Route::post('enroll/{course}', EnrollController::class)
    ->middleware('throttle:'.EnrollController::RATE_LIMITER)
    ->name('aether-lms.enroll');
