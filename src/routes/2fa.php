<?php

use ElgiborSolution\Support\Http\PackageRoutes;
use Illuminate\Support\Facades\Route;
use ESolution\Laravel2FA\Http\Controllers\TwoFAController;

// config('2fa.routes') = [enabled, prefix, middleware]; the per-IP throttle is always appended in code.
$throttle = 'throttle:'.(int) config('2fa.ip_rate_limit.max_per_minute', 10).',1';

PackageRoutes::api('2fa', function () {
    Route::post('/init-totp', [TwoFAController::class, 'initTotp'])->name('2fa.initTotp');
    Route::post('/confirm-totp', [TwoFAController::class, 'confirmTotp'])->name('2fa.confirmTotp');
    Route::post('/disable', [TwoFAController::class, 'disable'])->name('2fa.disable');
    Route::post('/create', [TwoFAController::class, 'createCode'])->name('2fa.create');
    Route::post('/validate', [TwoFAController::class, 'validateCode'])->name('2fa.validate');
}, ['middleware' => [...(array) config('2fa.routes.middleware', ['web', 'auth']), $throttle]]);
