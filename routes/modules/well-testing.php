<?php

use App\Domains\WellTesting\Http\ChokeController;
use App\Domains\WellTesting\Http\ReadingQualityController;
use App\Domains\WellTesting\Http\TestVesselTestController;
use App\Domains\WellTesting\Http\TVTestReadingController;
use App\Domains\WellTesting\Http\TVTestRequestController;
use App\Domains\WellTesting\Http\WellTestComparisonController;
use App\Domains\WellTesting\Http\WellTestingController;
use App\Domains\WellTesting\Http\WellTestResultsController;
use App\Http\Controllers\TestVesselController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('test-vessels/{testVessel}/tests', [TestVesselController::class, 'getTests'])
        ->name('test_vessels.get_tests');
    Route::get('/ajax/test-vessels/{testVessel}/info', [TestVesselController::class, 'getInfo'])
        ->name('ajax.test_vessels.info');
    Route::resource('test-vessels', TestVesselController::class)->names('test_vessels');

    Route::post('well-testing/wells/{well}/readings/{reading}/quality', [ReadingQualityController::class, 'update'])->name('well_testing.reading.quality');
    Route::get('well-testing', [WellTestingController::class, 'index'])->name('well_testing.index');
    Route::get('well-testing/create', [WellTestingController::class, 'create'])->name('well_testing.create');
    Route::get('well-testing/package-context', [WellTestingController::class, 'packageContext'])->name('well_testing.package_context');
    Route::post('well-testing', [WellTestingController::class, 'store'])->name('well_testing.store');
    Route::match(['GET', 'POST'], 'well-testing/wells/{well}/compare', [WellTestComparisonController::class, 'show'])->name('well_testing.compare');
    Route::get('well-testing/wells/{well}/results', [WellTestResultsController::class, 'show'])->name('well_testing.results');
    Route::get('tv-tests/{tvTest}/results', [WellTestResultsController::class, 'report'])->name('tv_tests.results');
    Route::get('well-testing/wells/{well}', [WellTestingController::class, 'show'])->name('well_testing.show');
    Route::post('well-testing/wells/{well}/finish', [WellTestingController::class, 'finish'])->name('well_testing.finish');
    Route::post('well-testing/wells/{well}/analyze', [WellTestingController::class, 'analyze'])->name('well_testing.analyze');
    Route::post('well-testing/wells/{well}/begin', [WellTestingController::class, 'begin'])->name('well_testing.begin');
    Route::post('well-testing/wells/{well}/assign', [WellTestingController::class, 'assign'])->name('well_testing.assign');
    Route::post('well-testing/wells/{well}/report', [WellTestingController::class, 'report'])->name('well_testing.report');
    Route::post('well-testing/wells/{well}/steps', [ChokeController::class, 'store'])->name('well_testing.steps.store');
    Route::post('well-testing/wells/{well}/steps/{step}/finish', [ChokeController::class, 'finish'])->name('well_testing.steps.finish');
    Route::post('well-testing/wells/{well}/simulate', [ChokeController::class, 'simulate'])->name('well_testing.simulate');
    // TV Test Requests
    Route::get('tv-test-requests/{tvTestRequest}/live', [TVTestReadingController::class, 'show'])->name('tv_test_requests.live');
    Route::get('tv-test-requests/{tvTestRequest}/readings', [TVTestReadingController::class, 'feed'])->name('tv_test_requests.readings');
    Route::post('tv-test-requests/{tvTestRequest}/wells/{well}/readings', [TVTestReadingController::class, 'store'])->middleware('throttle:60,1')->name('tv_test_requests.readings.store');
    Route::get('tv-test-requests/{tvTestRequest}/start/{well}', [TVTestRequestController::class, 'startTest'])
        ->name('tv_test_requests.start_test');
    Route::resource('tv-test-requests', TVTestRequestController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->names('tv_test_requests')
        ->parameters(['tv-test-requests' => 'tvTestRequest']);

    // TV Tests - approval/rejection
    Route::post('tv-tests/{tvTest}/approve', [TVTestRequestController::class, 'approveTest'])
        ->name('tv_tests.approve');
    Route::post('tv-tests/{tvTest}/reject', [TVTestRequestController::class, 'rejectTest'])
        ->name('tv_tests.reject');
    Route::post('tv-tests/{tvTest}/submit', [TestVesselTestController::class, 'submit'])
        ->name('tv_tests.submit');

    Route::get('tv-tests/compare', [TestVesselTestController::class, 'compare'])
        ->name('tv_tests.compare');
    Route::get('tv-tests/compare-result', [TestVesselTestController::class, 'compareResult'])
        ->name('tv_tests.compare_result');
    Route::resource('tv-tests', TestVesselTestController::class)
        ->names('tv_tests')
        ->parameters(['tv-tests' => 'tvTest']);
});
