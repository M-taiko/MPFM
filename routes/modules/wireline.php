<?php

use App\Domains\Wireline\Http\WirelineController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('wireline')->name('wireline.')->group(function () {
    $c = WirelineController::class;
    Route::get('/', [$c, 'dashboard'])->name('dashboard');
    Route::get('operations', [$c, 'index'])->name('operations');
    Route::get('operations/create', [$c, 'create'])->name('create');
    Route::post('operations', [$c, 'store'])->name('store');
    Route::get('operations/{operation}', [$c, 'show'])->name('show');
    Route::get('operations/{operation}/edit', [$c, 'edit'])->name('edit');
    Route::put('operations/{operation}', [$c, 'update'])->name('update');
    Route::delete('operations/{operation}', [$c, 'destroy'])->name('destroy');
    Route::post('operations/{operation}/runs', [$c, 'uploadRun'])->name('runs.upload');
    Route::delete('runs/{run}', [$c, 'destroyRun'])->name('runs.destroy');
    Route::post('runs/{run}/reanalyse', [$c, 'reanalyseRun'])->name('runs.reanalyse');
    Route::post('runs/{run}/stops', [$c, 'saveStops'])->name('runs.stops');
});
