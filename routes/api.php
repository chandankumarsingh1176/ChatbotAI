<?php

use Illuminate\Http\Request;

use App\Http\Controllers\Api\ChatApiController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/chat', [ChatApiController::class, 'handle']);
Route::get('/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify']);
Route::post('/whatsapp/webhook', [WhatsAppWebhookController::class, 'receive']);
