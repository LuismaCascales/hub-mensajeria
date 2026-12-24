<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\BotController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Webhooks\MetaWebhookController;
use App\Http\Middleware\AuthenticateCrm;
use Illuminate\Support\Facades\Route;

// Webhook único de Meta para todos los CRMs y clínicas.
Route::get('webhooks/meta', [MetaWebhookController::class, 'verify']);
Route::post('webhooks/meta', [MetaWebhookController::class, 'receive']);

// API para los CRMs. Ver docs/api.md.
Route::prefix('v1')->middleware([AuthenticateCrm::class, 'throttle:crm-api'])->group(function () {
    Route::put('accounts/{account}', [AccountController::class, 'upsert']);
    Route::get('accounts/{account}', [AccountController::class, 'show']);

    Route::get('accounts/{account}/bot', [BotController::class, 'show']);
    Route::put('accounts/{account}/bot', [BotController::class, 'update']);
    Route::get('accounts/{account}/ai-usage', [BotController::class, 'usage']);

    Route::get('accounts/{account}/conversations', [ConversationController::class, 'index']);
    Route::get('accounts/{account}/conversations/{conversation}', [ConversationController::class, 'show'])->whereNumber('conversation');
    Route::get('accounts/{account}/conversations/{conversation}/messages', [ConversationController::class, 'messages'])->whereNumber('conversation');
    Route::post('accounts/{account}/conversations/{conversation}/read', [ConversationController::class, 'markRead'])->whereNumber('conversation');
    Route::put('accounts/{account}/conversations/{conversation}/mode', [ConversationController::class, 'setMode'])->whereNumber('conversation');

    Route::post('accounts/{account}/messages', [MessageController::class, 'store']);
});
