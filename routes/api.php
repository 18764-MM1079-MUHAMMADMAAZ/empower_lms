<?php

use App\Modules\Integrations\Marketplace\Http\WebhookController;
use Illuminate\Support\Facades\Route;

// Signed by the Marketplace; there is no other way in. The limit is far above what it sends.
Route::post('/marketplace/webhooks', WebhookController::class)->name('api.marketplace.webhooks')->middleware('throttle:600,1');
