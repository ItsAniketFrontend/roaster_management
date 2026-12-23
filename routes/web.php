<?php

use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Company\CompanySettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeApp\MyRequestsController;
use App\Http\Controllers\EmployeeApp\MyShiftsController;
use App\Http\Controllers\People\EmployeeController;
use App\Http\Controllers\People\InvitationController;
use App\Http\Controllers\Requests\LeaveRequestController;
use App\Http\Controllers\Roster\RosterController;
use App\Http\Controllers\Roster\ShiftController;
use App\Http\Controllers\Roster\TimeOffController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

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

    // People (EmployeePolicy).
    Route::get('people', [EmployeeController::class, 'index'])->name('people.index');
    Route::post('people', [EmployeeController::class, 'store'])->name('people.store');
    Route::patch('people/{employee}', [EmployeeController::class, 'update'])->name('people.update');
    Route::post('people/{employee}/archive', [EmployeeController::class, 'archive'])->name('people.archive');
    Route::post('people/{employee}/restore', [EmployeeController::class, 'restore'])->name('people.restore');
    Route::post('people/{employee}/invitation', [InvitationController::class, 'store'])->name('people.invite');

    // Requests (LeaveRequestPolicy).
    Route::get('requests', [LeaveRequestController::class, 'index'])->name('requests.index');
    Route::post('leave-requests/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->name('leave-requests.approve');
    Route::post('leave-requests/{leaveRequest}/decline', [LeaveRequestController::class, 'decline'])->name('leave-requests.decline');

    // Company settings (CompanyPolicy, BranchPolicy, HolidayPolicy, ShiftTemplatePolicy).
    Route::get('company', [CompanySettingsController::class, 'show'])->name('company.show');
    Route::put('company/rules', [CompanySettingsController::class, 'updateRules'])->name('company.rules');
    Route::put('company/branches/{branch}', [CompanySettingsController::class, 'updateBranch'])->name('company.branches.update');
    Route::post('company/holidays', [CompanySettingsController::class, 'storeHoliday'])->name('company.holidays.store');
    Route::delete('company/holidays/{holiday}', [CompanySettingsController::class, 'destroyHoliday'])->name('company.holidays.destroy');
    Route::post('company/templates', [CompanySettingsController::class, 'storeTemplate'])->name('company.templates.store');
    Route::patch('company/templates/{template}', [CompanySettingsController::class, 'updateTemplate'])->name('company.templates.update');
    Route::delete('company/templates/{template}', [CompanySettingsController::class, 'destroyTemplate'])->name('company.templates.destroy');

    // Employee app: only the signed-in person's own data.
    Route::prefix('app')->name('app.')->group(function () {
        Route::get('/', [MyShiftsController::class, 'index'])->name('home');
        Route::get('requests', [MyRequestsController::class, 'index'])->name('requests');
        Route::post('leave-requests', [MyRequestsController::class, 'store'])->middleware('throttle:20,1')->name('leave-requests.store');
        Route::post('leave-requests/{leaveRequest}/cancel', [MyRequestsController::class, 'cancel'])->name('leave-requests.cancel');
    });
});

// Invite links: open to guests; the token is the proof.
Route::middleware('guest')->group(function () {
    Route::get('invite/{token}', [AcceptInvitationController::class, 'show'])->name('invitations.show');
    Route::post('invite/{token}', [AcceptInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.accept');
});

require __DIR__.'/settings.php';
