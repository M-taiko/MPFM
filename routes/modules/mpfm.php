<?php

use App\Domains\MPFM\Http\MPFMOperationalPlanController;
use App\Domains\MPFM\Http\MPFMTestController;
use Illuminate\Support\Facades\Route;

Route::resource('mpfm-operational-plans', MPFMOperationalPlanController::class)->names('mpfm_operational_plans');

// MPFM Test History and Analysis - More specific routes BEFORE resource
Route::middleware('auth')->group(function () {
    Route::get('/mpfm-tests/trending-dashboard', [MPFMTestController::class, 'trendingDashboard'])
        ->name('mpfm_tests.trending_dashboard');
    Route::get('/mpfm-tests/string-analysis/{oilString}', [MPFMTestController::class, 'stringAnalysis'])
        ->name('mpfm_tests.string_analysis');
    Route::get('/mpfm-tests/{mpfmTest}/history', [MPFMTestController::class, 'showWithHistory'])
        ->name('mpfm_tests.show_history');
    Route::post('/mpfm-tests/{mpfmTest}/revalidate', [MPFMTestController::class, 'revalidate'])
        ->name('mpfm_tests.revalidate');
    Route::get('/mpfm-tests/{mpfmTest}/download-log', [MPFMTestController::class, 'downloadLog'])
        ->name('mpfm_tests.download_log');
    Route::get('/mpfm-tests/{mpfmTest}/print', [MPFMTestController::class, 'print'])
        ->whereNumber('mpfmTest')
        ->name('mpfm_tests.print');
});

Route::resource('mpfm-tests', MPFMTestController::class)->names('mpfm_tests');

// MPFM Test Supervisor Review Actions - Role-based approval workflow
Route::middleware('auth')->group(function () {
    Route::post('/mpfm-tests/{mpfmTest}/approve-by-department', [MPFMTestController::class, 'approveByDepartment'])
        ->name('mpfm_tests.approve_by_department')
        ->middleware('auth');

    Route::post('/mpfm-tests/{mpfmTest}/approve-by-surveillance', [MPFMTestController::class, 'approveBySurveillance'])
        ->name('mpfm_tests.approve_by_surveillance')
        ->middleware('auth');

    Route::post('/mpfm-tests/{mpfmTest}/reject', [MPFMTestController::class, 'rejectTest'])
        ->name('mpfm_tests.reject')
        ->middleware('auth');

    Route::post('/mpfm-tests/{mpfmTest}/request-retest', [MPFMTestController::class, 'requestRetest'])
        ->name('mpfm_tests.request_retest');
});

// AJAX routes for dynamic dropdowns
Route::get('/ajax/operational-plans/towers/{oilFieldId}', [MPFMOperationalPlanController::class, 'getTowers'])->name('ajax.operational_plans.towers');
Route::get('/ajax/operational-plans/oil-strings/{towerId}', [MPFMOperationalPlanController::class, 'getOilStrings'])->name('ajax.operational_plans.oil_strings');
