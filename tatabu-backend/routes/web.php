<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OAuthController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('welcome');

Route::get('/oauth/redirect', [OAuthController::class, 'redirect'])->name('oauth.redirect');
Route::get('/oauth/callback', [OAuthController::class, 'callback'])->name('oauth.callback');
Route::get('/oauth/tiktok/callback', [\App\Http\Controllers\TikTokOAuthController::class, 'callback'])
    ->name('oauth.tiktok.callback');
Route::get('/oauth/zid/callback', [\App\Http\Controllers\ZidOAuthController::class, 'callback'])
    ->name('oauth.zid.callback');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
});

Route::post('/webhook', WebhookController::class)->name('webhook');
Route::post('/api/webhooks/salla', \App\Http\Controllers\Webhooks\SallaWebhookController::class);
Route::post('/api/webhooks/zid', \App\Http\Controllers\Webhooks\ZidWebhookController::class);
