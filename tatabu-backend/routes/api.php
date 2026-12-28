<?php

use App\Http\Controllers\Api\AdminBillingController;
use App\Http\Controllers\Api\AdminTrafficController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CollectController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProductsController;
use App\Http\Controllers\Api\SallaIntegrationController;
use App\Http\Controllers\Api\TikTokCampaignsController;
use App\Http\Controllers\Api\TrackingLinksController;
use App\Http\Controllers\Api\TikTokIntegrationController;
use App\Http\Controllers\Api\ZidIntegrationController;
use App\Http\Controllers\Webhooks\SallaWebhookController;
use App\Http\Controllers\Webhooks\ZidWebhookController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/salla', SallaWebhookController::class);
Route::post('/webhooks/zid', ZidWebhookController::class);

Route::post('/collect', CollectController::class)
    ->middleware('throttle:120,1');

Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login']);

Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])
    ->middleware('throttle:5,1');
Route::get('/password/reset/validate', [PasswordResetController::class, 'validateToken']);
Route::post('/password/reset', [PasswordResetController::class, 'reset']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/orders', [DashboardController::class, 'orders']);
    Route::get('/orders/{order}/journey', [DashboardController::class, 'orderJourney']);
    Route::get('/campaigns', [DashboardController::class, 'campaigns']);
    Route::get('/entry-links', [DashboardController::class, 'entryLinks']);
    Route::get('/tracking-links', [TrackingLinksController::class, 'index']);
    Route::post('/tracking-links', [TrackingLinksController::class, 'store']);
    Route::patch('/tracking-links/{trackingLink}', [TrackingLinksController::class, 'update']);
    Route::post('/tracking-links/{trackingLink}/archive', [TrackingLinksController::class, 'archive']);
    Route::post('/tracking-links/{trackingLink}/restore', [TrackingLinksController::class, 'restore']);
    Route::get('/tracking-links/{trackingLink}/behavior', [TrackingLinksController::class, 'behavior']);
    Route::get('/entry-urls', [DashboardController::class, 'entryUrlSuggestions']);
    Route::get('/products', [ProductsController::class, 'index']);
    Route::get('/product-insight-rules', [ProductsController::class, 'rules']);
    Route::put('/product-insight-rules', [ProductsController::class, 'updateRules']);
    Route::get('/products/{product}', [ProductsController::class, 'show']);

    Route::middleware(EnsureAdmin::class)->prefix('admin')->group(function () {
        Route::get('/subscribers', [AdminBillingController::class, 'subscribers']);
        Route::post('/subscribers', [AdminBillingController::class, 'storeSubscriber']);
        Route::get('/subscribers/{user}', [AdminBillingController::class, 'showSubscriber']);
        Route::patch('/subscribers/{user}', [AdminBillingController::class, 'updateSubscriber']);
        Route::post('/subscribers/{user}/suspend', [AdminBillingController::class, 'suspend']);
        Route::post('/subscribers/{user}/extend', [AdminBillingController::class, 'extend']);
        Route::post('/subscribers/{user}/price', [AdminBillingController::class, 'price']);
        Route::post('/subscribers/{user}/note', [AdminBillingController::class, 'note']);
        Route::post('/subscribers/{user}/invite', [AdminBillingController::class, 'invite']);
        Route::post('/subscribers/{user}/link-note', [AdminBillingController::class, 'linkNote']);
        Route::get('/plans', [AdminBillingController::class, 'plans']);
        Route::post('/plans', [AdminBillingController::class, 'storePlan']);
        Route::patch('/plans/{plan}', [AdminBillingController::class, 'updatePlan']);
        Route::get('/payments', [AdminBillingController::class, 'payments']);
        Route::post('/payments', [AdminBillingController::class, 'storePayment']);
        Route::get('/audit', [AdminBillingController::class, 'audit']);
    });

    Route::middleware(EnsureAdmin::class)->prefix('admin/traffic')->group(function () {
        Route::get('/sources', [AdminTrafficController::class, 'sources']);
        Route::post('/sources', [AdminTrafficController::class, 'storeSource']);
        Route::get('/rules', [AdminTrafficController::class, 'rules']);
        Route::post('/rules', [AdminTrafficController::class, 'storeRule']);
        Route::patch('/rules/{rule}', [AdminTrafficController::class, 'updateRule']);
        Route::get('/visits', [AdminTrafficController::class, 'visits']);
    });

    Route::get('/integrations/salla', [SallaIntegrationController::class, 'show']);
    Route::post('/integrations/salla/claim', [SallaIntegrationController::class, 'claim']);
    Route::post('/integrations/salla/send-claim-code', [SallaIntegrationController::class, 'sendClaimCode'])
        ->middleware('throttle:5,1');

    Route::get('/integrations/zid', [ZidIntegrationController::class, 'show']);
    Route::get('/integrations/zid/connect', [ZidIntegrationController::class, 'connect']);
    Route::post('/integrations/zid/claim', [ZidIntegrationController::class, 'claim']);
    Route::post('/integrations/zid/send-claim-code', [ZidIntegrationController::class, 'sendClaimCode'])
        ->middleware('throttle:5,1');

    Route::get('/integrations/tiktok', [TikTokIntegrationController::class, 'show']);
    Route::get('/integrations/tiktok/connect', [TikTokIntegrationController::class, 'connect']);
    Route::patch('/integrations/tiktok', [TikTokIntegrationController::class, 'update']);
    Route::delete('/integrations/tiktok', [TikTokIntegrationController::class, 'destroy']);
    Route::get('/tiktok/campaigns', [TikTokCampaignsController::class, 'index']);
    Route::get('/tiktok/campaigns/report', [TikTokCampaignsController::class, 'show']);
    Route::get('/tiktok/campaigns/export', [TikTokCampaignsController::class, 'export']);
    Route::post('/tiktok/campaigns/resync', [TikTokCampaignsController::class, 'resync']);
    Route::get('/identities/{identity}/journey', [DashboardController::class, 'identityJourney']);
});
