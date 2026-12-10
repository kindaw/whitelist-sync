<?php

use Illuminate\Support\Facades\Route;
use Kindaw\WhitelistSync\Http\ApiController;

// Launcher API (API.md). No session middleware, so no CSRF and no cookies; the Mojang handshake is the auth.
Route::middleware('throttle:whitelist-sync')->prefix('whitelist/v1/{id}')->where(['id' => '[A-Za-z0-9_-]{1,40}'])->group(function () {
    Route::post('challenge', [ApiController::class, 'challenge']);
    Route::get('status', [ApiController::class, 'status']);
    Route::post('request', [ApiController::class, 'request']);
    Route::post('redeem', [ApiController::class, 'redeem']);
});
