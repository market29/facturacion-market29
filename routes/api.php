<?php

use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

// Sin sesión ni CSRF: lo llama Telegram y se autentica con el secreto del webhook
Route::post('telegram/webhook', TelegramController::class)->name('telegram.webhook');
