<?php

use App\Http\Controllers\MetricsController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhook', WebhookController::class)->name('webhook');
Route::get('metrics', MetricsController::class)->name('metrics');
