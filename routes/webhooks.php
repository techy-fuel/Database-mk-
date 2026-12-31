<?php

use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Called by other systems: no session, no cookies. Each request proves itself with a signature.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive']);
