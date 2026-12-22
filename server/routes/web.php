<?php

use App\Http\Controllers\BrowserAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/play', [BrowserAuthController::class, 'index'])->name('play.index');
Route::post('/play/register', [BrowserAuthController::class, 'register'])
    ->middleware('throttle:5,1')->name('play.register');
Route::post('/play/login', [BrowserAuthController::class, 'login'])
    ->middleware('throttle:5,1')->name('play.login');
Route::post('/play/logout', [BrowserAuthController::class, 'logout'])
    ->middleware('auth:web')->name('play.logout');
