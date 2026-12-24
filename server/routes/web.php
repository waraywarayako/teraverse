<?php

use App\Http\Controllers\BrowserAuthController;
use App\Http\Controllers\BrowserEconomyController;
use App\Http\Controllers\BrowserWorldController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/play', [BrowserAuthController::class, 'index'])->name('play.index');
Route::post('/play/register', [BrowserAuthController::class, 'register'])
    ->middleware('throttle:5,1,auth-register')->name('play.register');
Route::post('/play/login', [BrowserAuthController::class, 'login'])
    ->middleware('throttle:5,1,auth-login')->name('play.login');
Route::post('/play/logout', [BrowserAuthController::class, 'logout'])
    ->middleware('auth:web')->name('play.logout');
Route::get('/play/world', [BrowserWorldController::class, 'show'])
    ->middleware(['auth:web', 'throttle:30,1,play-world'])->name('play.world');
Route::post('/play/land/starter/renew', [BrowserEconomyController::class, 'renewLease'])
    ->middleware(['auth:web', 'throttle:5,1,land-renewal'])->name('play.land.renew');
Route::middleware(['auth:web', 'throttle:10,1,game-actions'])->group(function (): void {
    Route::post('/play/supply/wheat/purchase', [BrowserEconomyController::class, 'purchaseWheat'])
        ->name('play.supply.purchase');
    Route::post('/play/supply/wheat-seeds/purchase', [BrowserEconomyController::class, 'purchaseWheatSeeds'])
        ->name('play.supply.seeds.purchase');
    Route::post('/play/production/jobs', [BrowserEconomyController::class, 'startJob'])
        ->name('play.production.start');
    Route::post('/play/production/jobs/{job}/complete', [BrowserEconomyController::class, 'completeJob'])
        ->whereNumber('job')->name('play.production.complete');
    Route::post('/play/production/equipment/{equipment}/repair', [BrowserEconomyController::class, 'repairTool'])
        ->whereNumber('equipment')->name('play.production.repair');
    Route::post('/play/production/auto-repair', [BrowserEconomyController::class, 'updateAutoRepair'])
        ->name('play.production.auto-repair');
    Route::post('/play/offline-report/acknowledge', [BrowserEconomyController::class, 'acknowledgeReport'])
        ->name('play.offline-report.acknowledge');
});
