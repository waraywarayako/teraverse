<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MarketBlockProposalController;
use App\Http\Controllers\MarketHistoryController;
use App\Http\Controllers\MarketReviewAppealController;
use App\Http\Controllers\MarketReviewController;
use App\Http\Controllers\MarketRoleChangeController;
use App\Http\Controllers\MarketRulesController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\StarterPlotController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1,auth-register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1,auth-login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->middleware('throttle:60,1,player-reads');
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::get('/wallet/statement', [WalletController::class, 'statement'])
    ->middleware(['auth:sanctum', 'throttle:60,1,player-reads']);
Route::get('/market/wheat/rules', [MarketRulesController::class, 'wheat'])
    ->middleware(['auth:sanctum', 'throttle:60,1,player-reads']);
Route::get('/market/wheat/history', [MarketHistoryController::class, 'wheat'])
    ->middleware(['auth:sanctum', 'throttle:30,1,market-reads']);
Route::get('/market/review-notices', [MarketReviewAppealController::class, 'notices'])
    ->middleware(['auth:sanctum', 'throttle:30,1,market-reads']);
Route::post('/market/review-notices/{proposal}/appeal', [MarketReviewAppealController::class, 'appeal'])
    ->whereNumber('proposal')->middleware(['auth:sanctum', 'throttle:5,1,market-appeals']);
Route::get('/admin/market/review-appeals', [MarketReviewAppealController::class, 'index'])
    ->middleware(['auth:sanctum', 'throttle:30,1,review-reads']);
Route::post('/admin/market/review-appeals/{appeal}/decision', [MarketReviewAppealController::class, 'decide'])
    ->whereNumber('appeal')->middleware(['auth:sanctum', 'throttle:5,1,review-actions']);
Route::get('/admin/market/review-cases', [MarketReviewController::class, 'index'])
    ->middleware(['auth:sanctum', 'throttle:30,1,review-reads']);
Route::get('/admin/market/review-cases/{case}/evidence', [MarketReviewController::class, 'evidence'])
    ->whereNumber('case')->middleware(['auth:sanctum', 'throttle:30,1,review-reads']);
Route::post('/admin/market/review-cases/{case}/dismiss', [MarketReviewController::class, 'dismiss'])
    ->whereNumber('case')->middleware(['auth:sanctum', 'throttle:5,1,review-actions']);
Route::post('/admin/market/review-cases/{case}/block-proposals', [MarketBlockProposalController::class, 'store'])
    ->whereNumber('case')->middleware(['auth:sanctum', 'throttle:5,1,review-actions']);
Route::get('/admin/market/block-proposals', [MarketBlockProposalController::class, 'index'])
    ->middleware(['auth:sanctum', 'throttle:30,1,review-reads']);
Route::post('/admin/market/block-proposals/{proposal}/decision', [MarketBlockProposalController::class, 'decide'])
    ->whereNumber('proposal')->middleware(['auth:sanctum', 'throttle:5,1,review-actions']);
Route::get('/admin/market/role-requests', [MarketRoleChangeController::class, 'index'])
    ->middleware(['auth:sanctum', 'throttle:30,1,review-reads']);
Route::post('/admin/market/role-requests', [MarketRoleChangeController::class, 'store'])
    ->middleware(['auth:sanctum', 'throttle:5,1,review-actions']);
Route::post('/admin/market/role-requests/{roleRequest}/decision', [MarketRoleChangeController::class, 'decide'])
    ->whereNumber('roleRequest')->middleware(['auth:sanctum', 'throttle:5,1,review-actions']);
Route::get('/supply/wheat', [SupplyController::class, 'wheat'])
    ->middleware(['auth:sanctum', 'throttle:60,1,player-reads']);
Route::get('/supply/wheat-seeds', [SupplyController::class, 'wheatSeeds'])
    ->middleware(['auth:sanctum', 'throttle:60,1,player-reads']);
Route::post('/supply/wheat/purchase', [SupplyController::class, 'purchaseWheat'])
    ->middleware(['auth:sanctum', 'throttle:10,1,game-actions']);
Route::post('/supply/wheat-seeds/purchase', [SupplyController::class, 'purchaseWheatSeeds'])
    ->middleware(['auth:sanctum', 'throttle:10,1,game-actions']);
Route::get('/production/state', [ProductionController::class, 'state'])
    ->middleware(['auth:sanctum', 'throttle:60,1,player-reads']);
Route::get('/land/starter', [StarterPlotController::class, 'show'])
    ->middleware(['auth:sanctum', 'throttle:60,1,player-reads']);
Route::post('/land/starter/renew', [StarterPlotController::class, 'renew'])
    ->middleware(['auth:sanctum', 'throttle:5,1,land-renewal']);
Route::post('/production/jobs', [ProductionController::class, 'start'])
    ->middleware(['auth:sanctum', 'throttle:10,1,game-actions']);
Route::post('/production/equipment/{equipment}/repair', [ProductionController::class, 'repair'])
    ->whereNumber('equipment')->middleware(['auth:sanctum', 'throttle:10,1,game-actions']);
Route::put('/production/tool-settings', [ProductionController::class, 'updateToolSettings'])
    ->middleware(['auth:sanctum', 'throttle:10,1,game-actions']);
Route::post('/production/jobs/{job}/complete', [ProductionController::class, 'complete'])
    ->whereNumber('job')->middleware(['auth:sanctum', 'throttle:10,1,game-actions']);
