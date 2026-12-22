<?php

use App\Http\Controllers\Roster\RosterController;
use App\Http\Controllers\Roster\ShiftController;
use App\Http\Controllers\Roster\TimeOffController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Roster (policies in BranchPolicy: view, manageRoster).
    Route::get('roster', [RosterController::class, 'index'])->name('roster.index');
    Route::get('branches/{branch}/roster', [RosterController::class, 'show'])->name('roster.show');
    Route::post('branches/{branch}/roster/publish', [RosterController::class, 'publish'])->name('roster.publish');
    Route::post('branches/{branch}/roster/copy-previous', [RosterController::class, 'copyPrevious'])->name('roster.copy-previous');
    Route::post('branches/{branch}/roster/clear', [RosterController::class, 'clear'])->name('roster.clear');

    Route::scopeBindings()->group(function () {
        Route::post('branches/{branch}/shifts', [ShiftController::class, 'store'])->name('shifts.store');
        Route::patch('branches/{branch}/shifts/{shift}', [ShiftController::class, 'update'])->name('shifts.update');
        Route::delete('branches/{branch}/shifts/{shift}', [ShiftController::class, 'destroy'])->name('shifts.destroy');
    });

    Route::post('branches/{branch}/time-off', [TimeOffController::class, 'store'])->name('time-off.store');
    Route::delete('branches/{branch}/time-off/{timeOff}', [TimeOffController::class, 'destroy'])->name('time-off.destroy');
});

require __DIR__.'/settings.php';
