<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

// Nothing is public except the login form. Registration and public password
// reset do not exist: the admin creates every account.

Route::get('/', [PortalController::class, 'root'])->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/account/password', [AccountController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [AccountController::class, 'update'])->name('account.password.update');

    // Unique per-user URL. The slug must belong to the signed-in user.
    Route::get('/c/{slug}', [PortalController::class, 'index'])->name('portal.home');
    Route::get('/c/{slug}/{calculator}', [PortalController::class, 'show'])->name('portal.calculator');
    Route::post('/c/{slug}/{calculator}/records', [PortalController::class, 'storeRecord'])
        ->middleware('throttle:30,1')->name('portal.records.store');
});

// Admin area at an obscure prefix. Guests and non-admins get a plain 404.
Route::prefix(config('portal.admin_path'))
    ->name('admin.')
    ->middleware(['admin', 'auth.session', 'active'])
    ->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::delete('/demo-accounts', [Admin\DemoController::class, 'destroy'])->name('demo.destroy');

        Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [Admin\UserController::class, 'create'])->name('users.create');
        Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [Admin\UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/link', [Admin\UserController::class, 'regenerateLink'])->name('users.link');
        Route::post('/users/{user}/toggle', [Admin\UserController::class, 'toggle'])->name('users.toggle');

        Route::get('/calculators', [Admin\CalculatorController::class, 'index'])->name('calculators.index');
        Route::get('/calculators/{calculator}', [Admin\CalculatorController::class, 'edit'])->name('calculators.edit');
        Route::put('/calculators/{calculator}', [Admin\CalculatorController::class, 'update'])->name('calculators.update');
        Route::match(['post', 'put'], '/calculators/{calculator}/preview', [Admin\CalculatorController::class, 'preview'])->name('calculators.preview');
        Route::get('/calculators/{calculator}/view', [Admin\CalculatorController::class, 'show'])->name('calculators.show');
        Route::post('/calculators/{calculator}/versions/{version}/restore', [Admin\CalculatorController::class, 'restore'])->name('calculators.restore');
        Route::post('/calculators/{calculator}/reset', [Admin\CalculatorController::class, 'reset'])->name('calculators.reset');

        Route::get('/branding', [Admin\BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('/branding', [Admin\BrandingController::class, 'update'])->name('branding.update');

        Route::get('/audit-log', [Admin\AuditLogController::class, 'index'])->name('audit.index');

        Route::get('/records', [Admin\RecordController::class, 'index'])->name('records.index');
        Route::get('/records/export/{format}', [Admin\RecordController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->name('records.export');
        Route::get('/records/{record}', [Admin\RecordController::class, 'show'])->whereNumber('record')->name('records.show');
        Route::get('/records/{record}/pdf', [Admin\RecordController::class, 'pdf'])->whereNumber('record')->name('records.pdf');
        Route::delete('/records/{record}', [Admin\RecordController::class, 'destroy'])->whereNumber('record')->name('records.destroy');
    });
