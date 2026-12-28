<?php

use App\Modules\Identity\Http\MarketplaceSignInController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::controller(MarketplaceSignInController::class)->group(function (): void {
    Route::middleware('throttle:30,1')->group(function (): void {
        Route::get('/auth/marketplace', 'redirect')->name('login');
        Route::get('/auth/marketplace/callback', 'callback')->name('auth.marketplace.callback');
    });

    Route::get('/welcome', 'welcome')->name('welcome');
    Route::post('/logout', 'logout')->name('logout');
    Route::get('/signed-out', 'signedOut')->name('signed-out');
});

if (app()->isLocal()) {
    Route::view('/dev/ui', 'dev.ui')->name('dev.ui');
}
