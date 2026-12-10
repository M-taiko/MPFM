<?php

use App\Domains\Packages\Http\PackageController;
use App\Domains\Packages\Http\PeopleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('packages')->name('packages.')->group(function () {
    Route::get('/people', [PeopleController::class, 'index'])->name('people');
    Route::post('/people', [PeopleController::class, 'store'])->name('people.store');
    Route::post('/appointments', [PeopleController::class, 'appoint'])->name('people.appoint');
    Route::post('/delegations', [PeopleController::class, 'grant'])->name('grants.store');
    Route::post('/delegations/{grant}/revoke', [PeopleController::class, 'revoke'])->name('grants.revoke');
    Route::get('/', [PackageController::class, 'index'])->name('index');
    Route::post('/', [PackageController::class, 'store'])->name('store');
    Route::post('/{package}/settings/workdays', [PackageController::class, 'policy'])->name('policy');
    Route::post('/{package}/assignments/{assignment}/attendance', [PackageController::class, 'attendance'])->name('attendance');
    Route::post('/{package}/assignments/{assignment}/approve-day', [PackageController::class, 'approveDay'])->name('approve_day');
    Route::post('/{package}/equipment/create', [PackageController::class, 'createEquipment'])->name('equipment.create');
    Route::post('/{package}/assignments/{assignment}/permissions', [PackageController::class, 'permissions'])->name('permissions');
    Route::post('/{package}/equipment', [PackageController::class, 'equipment'])->name('equipment');
    Route::post('/{package}/periods/{kind}/{period}/close', [PackageController::class, 'closePeriod'])->whereIn('kind', ['deployment', 'equipment'])->whereNumber('period')->name('period.close');
    Route::post('/{package}/assign', [PackageController::class, 'assignDirect'])->name('assign');
    Route::put('/{package}', [PackageController::class, 'update'])->name('update');
    Route::get('/{package}', [PackageController::class, 'show'])->name('show');
    Route::post('/{package}/crew-requests', [PackageController::class, 'crew'])->name('crew');
    Route::post('/{package}/crew-requests/{change}/decision', [PackageController::class, 'decision'])->name('decision');
    Route::post('/{package}/deployments', [PackageController::class, 'deploy'])->name('deploy');
});
