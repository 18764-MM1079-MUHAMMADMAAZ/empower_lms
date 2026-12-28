<?php

use App\Modules\Companies\Http\CompanySwitchController;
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

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/companies', [CompanySwitchController::class, 'choose'])->name('companies.choose');
    Route::post('/companies/switch', [CompanySwitchController::class, 'switch'])->name('companies.switch');

    // Every route in here needs a test in CompanyIsolationTest.
    Route::middleware('company')->group(function (): void {
        Route::livewire('/dashboard', 'pages::dashboard')->name('dashboard');
        Route::livewire('/company/people', 'pages::company.people')->name('company.people');
        Route::livewire('/company/people/{member}', 'pages::company.person')->name('company.person')->whereNumber('member');
    });

    Route::middleware('platform')->prefix('platform')->name('platform.')->group(function (): void {
        Route::livewire('/companies', 'pages::platform.companies')->name('companies');
    });
});

if (app()->isLocal()) {
    Route::view('/dev/ui', 'dev.ui')->name('dev.ui');
}
