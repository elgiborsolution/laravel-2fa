<?php

use Illuminate\Support\Facades\Route;
use ESolution\Laravel2FA\Http\Controllers\TwoFAController;

$throttle = 'throttle:'.(int) config('2fa.ip_rate_limit.max_per_minute', 10).',1';

Route::middleware(['web', 'auth', $throttle])->prefix('2fa')->group(function() {
    Route::post('/init-totp', [TwoFAController::class, 'initTotp'])->name('2fa.initTotp');
    Route::post('/confirm-totp', [TwoFAController::class, 'confirmTotp'])->name('2fa.confirmTotp');
    Route::post('/disable', [TwoFAController::class, 'disable'])->name('2fa.disable');
    Route::post('/create', [TwoFAController::class, 'createCode'])->name('2fa.create');
    Route::post('/validate', [TwoFAController::class, 'validateCode'])->name('2fa.validate');
});
