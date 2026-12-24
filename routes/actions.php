<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use UAMSWeb\Aether\Lms\Certificates\DownloadController;
use UAMSWeb\Aether\Lms\Certificates\VerifyController;
use UAMSWeb\Aether\Lms\Enrollment\EnrollController;
use UAMSWeb\Aether\Lms\Progress\CompleteController;
use UAMSWeb\Aether\Lms\Quizzes\QuizController;
use UAMSWeb\Aether\Lms\Views\StylesheetController;

// Statamic serves these under its action prefix and the add-on's slug, in the `web` middleware group, which checks the CSRF token
Route::post('enroll/{course}', EnrollController::class)
    ->middleware('throttle:'.EnrollController::RATE_LIMITER)
    ->name('aether-lms.enroll');

Route::post('complete/{entry}', CompleteController::class)
    ->middleware('throttle:'.CompleteController::RATE_LIMITER)
    ->name('aether-lms.complete');

Route::post('quiz/{quiz}', QuizController::class)
    ->middleware('throttle:'.QuizController::RATE_LIMITER)
    ->name('aether-lms.quiz');

Route::get('certificates/{code}', VerifyController::class)
    ->middleware('throttle:'.VerifyController::RATE_LIMITER)
    ->name('aether-lms.certificate.verify');

Route::get('certificates/{code}/download', DownloadController::class)
    ->middleware('throttle:'.VerifyController::RATE_LIMITER)
    ->name('aether-lms.certificate.download');

// The stylesheet is the same for everyone and cached publicly, so it starts no session, sets no cookie and is never the session's previous URL
Route::get('assets/lms.css', StylesheetController::class)
    ->withoutMiddleware([StartSession::class, AddQueuedCookiesToResponse::class, ShareErrorsFromSession::class, VerifyCsrfToken::class, PreventRequestForgery::class])
    ->name('aether-lms.stylesheet');
