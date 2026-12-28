<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

if (app()->isLocal()) {
    Route::view('/dev/ui', 'dev.ui')->name('dev.ui');
}
