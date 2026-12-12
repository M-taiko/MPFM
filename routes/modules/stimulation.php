<?php

use App\Domains\Stimulation\Http\EquipmentController;
use App\Domains\Stimulation\Http\StimulationController;
use App\Domains\Stimulation\Http\StimulationPackageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('stimulation')->name('stimulation.')->group(function () {
    Route::get('/', [StimulationController::class, 'dashboard'])->name('dashboard');

    Route::get('equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::get('equipment/create', [EquipmentController::class, 'create'])->name('equipment.create');
    Route::post('equipment', [EquipmentController::class, 'store'])->name('equipment.store');
    Route::get('equipment/{equipment}', [EquipmentController::class, 'show'])->whereNumber('equipment')->name('equipment.show');
    Route::get('equipment/{equipment}/edit', [EquipmentController::class, 'edit'])->whereNumber('equipment')->name('equipment.edit');
    Route::put('equipment/{equipment}', [EquipmentController::class, 'update'])->whereNumber('equipment')->name('equipment.update');
    Route::delete('equipment/{equipment}', [EquipmentController::class, 'destroy'])->whereNumber('equipment')->name('equipment.destroy');

    Route::get('packages', [StimulationPackageController::class, 'index'])->name('packages.index');
    Route::post('packages', [StimulationPackageController::class, 'store'])->name('packages.store');
    Route::get('packages/{package}', [StimulationPackageController::class, 'show'])->whereNumber('package')->name('packages.show');
    Route::post('packages/{package}/equipment', [StimulationPackageController::class, 'attach'])->whereNumber('package')->name('packages.equipment.attach');
    Route::post('packages/{package}/equipment/{period}/release', [StimulationPackageController::class, 'release'])->whereNumber('package')->whereNumber('period')->name('packages.equipment.release');
});

Route::middleware('auth')->prefix('stimulation')->name('stimulation.')->group(function () {
    Route::get('chemicals', [\App\Domains\Stimulation\Http\ChemicalController::class, 'index'])->name('chemicals.index');
    Route::get('chemicals/create', [\App\Domains\Stimulation\Http\ChemicalController::class, 'create'])->name('chemicals.create');
    Route::post('chemicals', [\App\Domains\Stimulation\Http\ChemicalController::class, 'store'])->name('chemicals.store');
    Route::get('chemicals/{chemical}', [\App\Domains\Stimulation\Http\ChemicalController::class, 'show'])->whereNumber('chemical')->name('chemicals.show');
    Route::get('chemicals/{chemical}/edit', [\App\Domains\Stimulation\Http\ChemicalController::class, 'edit'])->whereNumber('chemical')->name('chemicals.edit');
    Route::put('chemicals/{chemical}', [\App\Domains\Stimulation\Http\ChemicalController::class, 'update'])->whereNumber('chemical')->name('chemicals.update');
    Route::delete('chemicals/{chemical}', [\App\Domains\Stimulation\Http\ChemicalController::class, 'destroy'])->whereNumber('chemical')->name('chemicals.destroy');

    Route::get('stock', [\App\Domains\Stimulation\Http\StockController::class, 'index'])->name('stock.index');
    Route::get('stock/create', [\App\Domains\Stimulation\Http\StockController::class, 'create'])->name('stock.create');
    Route::post('stock', [\App\Domains\Stimulation\Http\StockController::class, 'store'])->name('stock.store');

    Route::get('requests', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'index'])->name('requests.index');
    Route::get('requests/create', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'create'])->name('requests.create');
    Route::post('requests', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'store'])->name('requests.store');
    Route::get('requests/{chemicalRequest}', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'show'])->whereNumber('chemicalRequest')->name('requests.show');
    Route::post('requests/{chemicalRequest}/decision', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'decision'])->whereNumber('chemicalRequest')->name('requests.decision');
    Route::post('requests/{chemicalRequest}/cancel', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'cancel'])->whereNumber('chemicalRequest')->name('requests.cancel');
    Route::post('requests/{chemicalRequest}/close', [\App\Domains\Stimulation\Http\ChemicalRequestController::class, 'close'])->whereNumber('chemicalRequest')->name('requests.close');
});

Route::middleware('auth')->prefix('stimulation')->name('stimulation.')->group(function () {
    $c = \App\Domains\Stimulation\Http\OperationController::class;
    Route::get('operations', [$c, 'index'])->name('operations.index');
    Route::get('operations/create', [$c, 'create'])->name('operations.create');
    Route::post('operations', [$c, 'store'])->name('operations.store');
    Route::get('operations/{operation}', [$c, 'show'])->whereNumber('operation')->name('operations.show');
    Route::get('operations/{operation}/edit', [$c, 'edit'])->whereNumber('operation')->name('operations.edit');
    Route::put('operations/{operation}', [$c, 'update'])->whereNumber('operation')->name('operations.update');
    Route::post('operations/{operation}/stages', [$c, 'addStage'])->whereNumber('operation')->name('operations.stages.store');
    Route::put('operations/{operation}/stages/{stage}', [$c, 'updateStage'])->whereNumber('operation')->whereNumber('stage')->name('operations.stages.update');
    Route::put('operations/{operation}/readings/{reading}', [$c, 'updateReading'])->whereNumber('operation')->whereNumber('reading')->name('operations.readings.update');
    Route::delete('operations/{operation}/stages/{stage}', [$c, 'removeStage'])->whereNumber('operation')->whereNumber('stage')->name('operations.stages.destroy');
    Route::post('operations/{operation}/start', [$c, 'start'])->whereNumber('operation')->name('operations.start');
    Route::post('operations/{operation}/complete', [$c, 'complete'])->whereNumber('operation')->name('operations.complete');
    Route::post('operations/{operation}/approval', [$c, 'approve'])->whereNumber('operation')->name('operations.approval');
    Route::post('operations/{operation}/reopen', [$c, 'reopen'])->whereNumber('operation')->name('operations.reopen');
    Route::post('operations/{operation}/cancel', [$c, 'cancel'])->whereNumber('operation')->name('operations.cancel');
    Route::post('operations/{operation}/evaluation', [$c, 'evaluate'])->whereNumber('operation')->name('operations.evaluation');
    Route::post('operations/{operation}/readings', [$c, 'storeReading'])->whereNumber('operation')->name('operations.readings.store');
    Route::post('operations/{operation}/readings/import', [$c, 'importReadings'])->whereNumber('operation')->name('operations.readings.import');
    Route::delete('operations/{operation}/readings/{reading}', [$c, 'destroyReading'])->whereNumber('operation')->whereNumber('reading')->name('operations.readings.destroy');
    Route::post('operations/{operation}/consumption', [$c, 'consume'])->whereNumber('operation')->name('operations.consume');
});
