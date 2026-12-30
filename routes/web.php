<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\CodeController;
use App\Http\Controllers\Admin\LandlordController;
use App\Http\Controllers\AdvanceEntryController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BuildingController;
use App\Http\Controllers\DepositEntryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\KhqrController;
use App\Http\Controllers\LeaseChargeController;
use App\Http\Controllers\LeaseController;
use App\Http\Controllers\LeaseOccupantController;
use App\Http\Controllers\LeaseRentController;
use App\Http\Controllers\MeterReadingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RenterController;
use App\Http\Controllers\RenterMergeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomMeterController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\TelegramController;
use App\Http\Middleware\EnsureAdminCode;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\ResolveAccount;
use Illuminate\Support\Facades\Route;

Route::post('language', [ProfileController::class, 'language'])->name('language');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login']);
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');

    Route::get('forgot-password', [ForgotPasswordController::class, 'show'])->name('password.forgot');
    Route::post('forgot-password', [ForgotPasswordController::class, 'send'])->middleware('throttle:forgot');
    Route::get('forgot-password/code', [ForgotPasswordController::class, 'edit'])->name('password.code');
    Route::post('forgot-password/code', [ForgotPasswordController::class, 'update'])->middleware('throttle:forgot-code');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit')->middleware(ResolveAccount::class.':optional');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::middleware(EnsurePasswordChanged::class)->group(function () {
        Route::post('profile/telegram', [ProfileController::class, 'connectTelegram'])->name('profile.telegram')->middleware('throttle:10,1');
        Route::delete('profile/telegram', [ProfileController::class, 'disconnectTelegram'])->name('profile.telegram.disconnect');
        Route::put('profile/morning', [ProfileController::class, 'morning'])->name('profile.morning');
    });

    // Choosing a business. These also work for someone with no business yet.
    Route::middleware(EnsurePasswordChanged::class)->group(function () {
        Route::get('businesses', [AccountController::class, 'index'])->name('accounts.index')->middleware(ResolveAccount::class.':optional');
        Route::post('businesses', [AccountController::class, 'store'])->name('accounts.store')->middleware('throttle:register');
        Route::post('businesses/{ulid}/switch', [AccountController::class, 'switch'])->name('accounts.switch');
        Route::post('businesses/{ulid}/accept', [AccountController::class, 'accept'])->name('accounts.accept');
        Route::post('businesses/{ulid}/decline', [AccountController::class, 'decline'])->name('accounts.decline');
    });

    // For the people who run Serei Rooms. No business is open here.
    Route::middleware([EnsurePasswordChanged::class, 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('code', [CodeController::class, 'show'])->name('code');
        Route::post('code', [CodeController::class, 'send'])->name('code.send');
        Route::post('code/check', [CodeController::class, 'check'])->name('code.check');
    });
    Route::middleware([EnsurePasswordChanged::class, 'can:admin', EnsureAdminCode::class])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [LandlordController::class, 'index'])->name('landlords');
        Route::get('landlords/{account}', [LandlordController::class, 'show'])->name('landlords.show');
        Route::put('landlords/{account}/plan', [LandlordController::class, 'plan'])->name('landlords.plan');
        Route::post('landlords/{account}/suspend', [LandlordController::class, 'suspend'])->name('landlords.suspend');
        Route::post('landlords/{account}/reopen', [LandlordController::class, 'reopen'])->name('landlords.reopen');
        Route::post('landlords/{account}/open', [LandlordController::class, 'open'])->name('landlords.open');
        Route::post('leave', [LandlordController::class, 'leave'])->name('leave');
    });

    // Everything below works inside one business.
    Route::middleware([EnsurePasswordChanged::class, ResolveAccount::class])->group(function () {
        Route::get('/', [BuildingController::class, 'index'])->name('home');

        Route::middleware('can:manage-property')->group(function () {
            Route::resource('buildings', BuildingController::class)->except(['index', 'show']);
            Route::get('buildings/{building}/direct-rooms', [RoomMeterController::class, 'edit'])->name('direct-rooms.edit');
            Route::put('buildings/{building}/direct-rooms', [RoomMeterController::class, 'update'])->name('direct-rooms.update');
            Route::get('buildings/{building}/rooms/create', [RoomController::class, 'create'])->name('rooms.create');
            Route::post('buildings/{building}/rooms', [RoomController::class, 'store'])->name('rooms.store');
            Route::get('rooms/{room}/edit', [RoomController::class, 'edit'])->name('rooms.edit');
            Route::put('rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');

            Route::resource('renters', RenterController::class)->only(['create', 'store', 'edit', 'update']);

            Route::get('rooms/{room}/leases/create', [LeaseController::class, 'create'])->name('leases.create');
            Route::post('rooms/{room}/leases', [LeaseController::class, 'store'])->name('leases.store');
            Route::resource('leases', LeaseController::class)->only(['edit', 'update', 'destroy']);
            Route::post('leases/{lease}/start', [LeaseController::class, 'start'])->name('leases.start');
            Route::post('leases/{lease}/end', [LeaseController::class, 'end'])->name('leases.end');

            Route::post('leases/{lease}/rents', [LeaseRentController::class, 'store'])->name('rents.store');
            Route::post('rents/{rent}/void', [LeaseRentController::class, 'void'])->name('rents.void');
            Route::post('leases/{lease}/occupants', [LeaseOccupantController::class, 'store'])->name('occupants.store');
            Route::post('occupants/{occupant}/report', [LeaseOccupantController::class, 'report'])->name('occupants.report');
            Route::post('occupants/{occupant}/leave', [LeaseOccupantController::class, 'leave'])->name('occupants.leave');
            Route::post('leases/{lease}/charges', [LeaseChargeController::class, 'store'])->name('charges.store');
            Route::post('charges/{charge}/stop', [LeaseChargeController::class, 'stop'])->name('charges.stop');
            Route::post('leases/{lease}/deposits', [DepositEntryController::class, 'store'])->name('deposits.store');
            Route::post('deposits/{deposit}/void', [DepositEntryController::class, 'void'])->name('deposits.void');

            Route::post('leases/{lease}/advances', [AdvanceEntryController::class, 'store'])->name('advances.store');
            Route::post('advances/{advance}/void', [AdvanceEntryController::class, 'void'])->name('advances.void');

            Route::post('leases/{lease}/readings', [MeterReadingController::class, 'storeOne'])->name('readings.storeOne');
            Route::post('readings/{reading}/void', [MeterReadingController::class, 'void'])->name('readings.void');
            Route::get('buildings/{building}/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::post('buildings/{building}/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
            Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
            Route::get('report', [ReportController::class, 'show'])->name('report');
            Route::get('report/download', [ReportController::class, 'download'])->name('report.download')->middleware('throttle:30,1');
            Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
            Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
            Route::post('expenses/{expense}/void', [ExpenseController::class, 'void'])->name('expenses.void');
            Route::get('expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
            Route::get('debts', [PaymentController::class, 'debts'])->name('debts');
            Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
            Route::post('payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void');
            Route::get('khqr/{currency}', [KhqrController::class, 'show'])->name('khqr.show');

            Route::post('invoices/{invoice}/telegram', [TelegramController::class, 'send'])->name('invoices.telegram')->middleware('throttle:60,1');
            Route::post('renters/{renter}/telegram', [TelegramController::class, 'invite'])->name('renters.telegram');
            Route::delete('renters/{renter}/telegram', [TelegramController::class, 'disconnect'])->name('renters.telegram.disconnect');

            Route::post('renters/{renter}/documents', [DocumentController::class, 'storeForRenter'])->name('renters.documents');
            Route::post('leases/{lease}/documents', [DocumentController::class, 'storeForLease'])->name('leases.documents');
            Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
            Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
        });

        // Caretakers can open these too, but only for their own buildings.
        Route::get('buildings/{building}', [BuildingController::class, 'show'])->name('buildings.show');
        Route::get('buildings/{building}/readings', [MeterReadingController::class, 'index'])->name('readings.index');
        Route::post('buildings/{building}/readings', [MeterReadingController::class, 'store'])->name('readings.store');
        Route::get('rooms/{room}', [RoomController::class, 'show'])->name('rooms.show');
        Route::get('leases/{lease}', [LeaseController::class, 'show'])->name('leases.show');
        Route::resource('renters', RenterController::class)->only(['index', 'show']);

        Route::middleware('can:manage-account')->group(function () {
            Route::get('renters/{renter}/merge', [RenterMergeController::class, 'show'])->name('renters.merge');
            Route::post('renters/{renter}/merge', [RenterMergeController::class, 'store'])->name('renters.merge.store');
            Route::get('settings', [AccountController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [AccountController::class, 'update'])->name('settings.update');
            Route::post('khqr/{currency}', [KhqrController::class, 'store'])->name('khqr.store');
            Route::delete('khqr/{currency}', [KhqrController::class, 'destroy'])->name('khqr.destroy');
            Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
            Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');
            Route::post('staff', [StaffController::class, 'store'])->name('staff.store')->middleware('throttle:staff');
            Route::get('staff/{ulid}/edit', [StaffController::class, 'edit'])->name('staff.edit');
            Route::put('staff/{ulid}', [StaffController::class, 'update'])->name('staff.update');
            Route::get('activity', [AuditLogController::class, 'index'])->name('activity.index');
        });
    });
});

// Unknown links also get the language and session, for the error page.
Route::fallback(fn () => abort(404));
