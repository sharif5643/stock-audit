<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RoundController;
use App\Http\Middleware\EnsureShopLogin;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(EnsureShopLogin::class)->controller(RoundController::class)->group(function () {
    Route::get('/', 'index')->name('rounds.index');
    Route::get('/rounds/new', 'create')->name('rounds.create');
    Route::post('/rounds', 'store')->name('rounds.store');
    Route::get('/rounds/{round}/count', 'count')->name('rounds.count');
    Route::post('/rounds/{round}/scan', 'scan')->middleware('throttle:240,1')->name('rounds.scan');
    Route::post('/rounds/{round}/qty', 'setQty')->name('rounds.qty');
    Route::post('/rounds/{round}/unit/remove', 'removeUnit')->name('rounds.unit.remove');
    Route::post('/rounds/{round}/extra/remove', 'removeExtra')->name('rounds.extra.remove');
    Route::get('/rounds/{round}', 'show')->name('rounds.show');
    Route::post('/rounds/{round}/recount', 'recount')->name('rounds.recount');
    Route::post('/rounds/{round}/submit', 'submit')->name('rounds.submit');
    Route::post('/rounds/{round}/refresh', 'refresh')->name('rounds.refresh');
    Route::post('/rounds/{round}/cancel', 'cancel')->name('rounds.cancel');
    Route::get('/rounds/{round}/report', 'report')->name('rounds.report');
});
