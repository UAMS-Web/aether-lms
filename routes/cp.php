<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\Lms\Reporting\ReportsController;

// Statamic serves these under its Control Panel prefix, to a signed-in Control Panel user; the controller checks the reporting switch and permission
Route::get('aether-lms/reports', [ReportsController::class, 'index'])->name(ReportsController::INDEX);
Route::get('aether-lms/reports/export', [ReportsController::class, 'export'])->name(ReportsController::EXPORT);
Route::get('aether-lms/reports/reviews', [ReportsController::class, 'reviews'])->name(ReportsController::REVIEWS);
Route::post('aether-lms/reports/reviews/{attempt}', [ReportsController::class, 'mark'])->whereNumber('attempt')->name(ReportsController::MARK);
