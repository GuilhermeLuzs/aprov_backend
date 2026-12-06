<?php

use App\Http\Controllers\AccessoryController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GuidedCameraController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemReviewController;
use App\Http\Controllers\MasterAccountController;
use App\Http\Controllers\MasterOverviewController;
use App\Http\Controllers\MasterQueueController;
use App\Http\Controllers\MauricioChatController;
use App\Http\Controllers\MeItemController;
use App\Http\Controllers\PanelAuthController;
use App\Http\Controllers\PanelCoinController;
use App\Http\Controllers\PanelCompanyController;
use App\Http\Controllers\PanelCouponController;
use App\Http\Controllers\PanelItemController;
use App\Http\Controllers\PanelItemMediaController;
use App\Http\Controllers\PanelItemQrCodeController;
use App\Http\Controllers\PanelOverviewController;
use App\Http\Controllers\PanelStoreIntegrationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\ReactionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RewardPreviewController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('panel/login', [PanelAuthController::class, 'login']);
    Route::post('panel/register', [PanelAuthController::class, 'register']);
    Route::post('password/forgot', [PasswordResetController::class, 'forgot']);
    Route::post('password/reset', [PasswordResetController::class, 'reset']);
});

Route::middleware(['auth:sanctum', 'role:company,master', 'throttle:api'])->prefix('panel')->group(function () {
    Route::get('me', [PanelAuthController::class, 'me']);
    Route::patch('me', [PanelAuthController::class, 'update']);
    Route::put('me/password', [PanelAuthController::class, 'changePassword']);
    Route::post('logout', [PanelAuthController::class, 'logout']);
});

Route::middleware(['auth:sanctum', 'role:company', 'throttle:api'])->prefix('panel')->group(function () {
    Route::patch('company', [PanelCompanyController::class, 'update']);
    Route::post('deactivate', [PanelCompanyController::class, 'deactivate']);
    Route::get('items', [PanelItemController::class, 'index']);
    Route::post('items', [PanelItemController::class, 'store']);
    Route::get('items/{panelItem}', [PanelItemController::class, 'show']);
    Route::put('items/{panelItem}', [PanelItemController::class, 'update']);
    Route::patch('items/{panelItem}/status', [PanelItemController::class, 'status']);
    Route::get('items/{panelItem}/metrics', [PanelItemController::class, 'metrics']);
    Route::get('items/{panelItem}/qr-code', [PanelItemQrCodeController::class, 'show']);
    Route::patch('items/{panelItem}/qr-code', [PanelItemQrCodeController::class, 'update']);
    Route::post('items/{panelItem}/qr-code/regenerate', [PanelItemQrCodeController::class, 'regenerate']);
    Route::post('item-media', [PanelItemMediaController::class, 'store'])->middleware('throttle:uploads');
    Route::get('coin', [PanelCoinController::class, 'show']);
    Route::put('coin', [PanelCoinController::class, 'update']);
    Route::patch('coin/status', [PanelCoinController::class, 'status']);
    Route::get('coin/performance', [PanelCoinController::class, 'performance']);
    Route::get('overview', [PanelOverviewController::class, 'show']);
    Route::get('coupons', [PanelCouponController::class, 'index']);
    Route::post('coupons', [PanelCouponController::class, 'store']);
    Route::patch('coupons/{panelCoupon}/status', [PanelCouponController::class, 'status']);
    Route::post('coupons/{panelCoupon}/codes', [PanelCouponController::class, 'addCodes']);
    Route::delete('coupons/{panelCoupon}/codes/{code}', [PanelCouponController::class, 'removeCode'])->whereNumber('code');
    Route::delete('coupons/{panelCoupon}', [PanelCouponController::class, 'destroy']);
    Route::get('store-integration', [PanelStoreIntegrationController::class, 'show']);
    Route::put('store-integration', [PanelStoreIntegrationController::class, 'update']);
    Route::post('store-integration/key', [PanelStoreIntegrationController::class, 'regenerateKey']);
    Route::post('store-integration/test', [PanelStoreIntegrationController::class, 'test'])->middleware('throttle:uploads');
    Route::delete('store-integration', [PanelStoreIntegrationController::class, 'disconnect']);
});

Route::middleware(['auth:sanctum', 'role:master', 'throttle:api'])->prefix('panel/master')->group(function () {
    Route::get('queues', [MasterQueueController::class, 'show']);
    Route::get('overview', [MasterOverviewController::class, 'show']);
    Route::get('accounts', [MasterAccountController::class, 'search']);
    Route::get('customers/{customer}', [MasterAccountController::class, 'showCustomer'])->whereNumber('customer');
    Route::get('companies/{company}', [MasterAccountController::class, 'showCompany'])->whereNumber('company');
    Route::post('access', [MasterAccountController::class, 'changeAccess']);
    Route::post('reports/resolve', [MasterQueueController::class, 'resolve']);
    Route::put('assignments', [MasterQueueController::class, 'assign']);
    Route::post('tickets/{ticket}/messages', [MasterQueueController::class, 'reply']);
    Route::patch('tickets/{ticket}/status', [MasterQueueController::class, 'status']);
});

Route::middleware(['auth:sanctum', 'role:customer', 'throttle:api'])->group(function () {
    Route::get('me/tickets', [SupportTicketController::class, 'index']);
    Route::post('me/tickets', [SupportTicketController::class, 'store']);
    Route::get('me/tickets/{ticket}', [SupportTicketController::class, 'show']);
    Route::post('me/tickets/{ticket}/messages', [SupportTicketController::class, 'reply']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::get('me', [AuthController::class, 'me']);
    Route::patch('me/profile', [AccountController::class, 'updateProfile']);
    Route::put('me/privacy', [AccountController::class, 'updatePrivacy']);
    Route::post('me/avatar', [AccountController::class, 'updateAvatar'])->middleware('throttle:uploads');
    Route::delete('me/avatar', [AccountController::class, 'removeAvatar']);
    Route::post('me/deactivate', [AccountController::class, 'deactivate']);
    Route::put('me/preferences', [PreferencesController::class, 'update']);
    Route::get('me/wallet', [WalletController::class, 'show']);
    Route::get('accessories', [AccessoryController::class, 'index']);
    Route::post('accessories/{slug}/buy', [AccessoryController::class, 'buy'])->where('slug', '[a-z0-9-]{1,40}');
    Route::put('me/equipped', [AccessoryController::class, 'equip']);
    Route::get('me/badges', [BadgeController::class, 'index']);
    Route::put('me/badges/{badge}/featured', [BadgeController::class, 'feature'])->whereNumber('badge');
    Route::get('me/redemptions', [CouponController::class, 'mine']);
    Route::get('coupons/companies', [CouponController::class, 'companies']);
    Route::get('companies/{company}/coupons', [CouponController::class, 'forCompany']);
    Route::post('coupons/{coupon}/redeem', [CouponController::class, 'redeem'])->middleware('throttle:uploads');
    Route::get('me/reviews', [ReviewController::class, 'mine']);
    Route::get('me/items', [MeItemController::class, 'index']);
    Route::put('me/items/{item}/{state}', [MeItemController::class, 'update']);
    Route::delete('me/items/{item}/{state}', [MeItemController::class, 'destroy']);

    Route::get('home', [HomeController::class, 'index']);
    Route::get('companies', [CompanyController::class, 'index']);
    Route::get('companies/{company}', [CompanyController::class, 'show']);
    Route::get('companies/{company}/items', [CompanyController::class, 'items']);
    Route::get('items', [ItemController::class, 'index']);
    Route::get('items/{item}', [ItemController::class, 'show']);
    Route::get('items/{item}/reviews', [ItemReviewController::class, 'index']);
    Route::get('items/{item}/tags', [ItemController::class, 'tags']);
    Route::get('tags', [TagController::class, 'index']);

    Route::get('feed', [FeedController::class, 'index']);
    Route::post('reviews', [ReviewController::class, 'store']);
    Route::get('reviews/{review}', [ReviewController::class, 'show']);
    Route::patch('reviews/{review}', [ReviewController::class, 'update']);
    Route::delete('reviews/{review}/author', [ReviewController::class, 'removeAuthor']);
    Route::put('reviews/{review}/reaction', [ReactionController::class, 'reactToReview']);
    Route::delete('reviews/{review}/reaction', [ReactionController::class, 'removeReviewReaction']);
    Route::post('items/{item}/reward-preview', [RewardPreviewController::class, 'show']);
    Route::post('items/{item}/mauricio-chat', [MauricioChatController::class, 'reply']);
    Route::post('guided-camera/frames', [GuidedCameraController::class, 'analyze'])->middleware('throttle:guided-camera');
    Route::post('qr-codes/resolve', [QrCodeController::class, 'resolve']);

    Route::get('reviews/{review}/comments', [CommentController::class, 'index']);
    Route::post('reviews/{review}/comments', [CommentController::class, 'store']);
    Route::patch('comments/{comment}', [CommentController::class, 'update']);
    Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
    Route::put('comments/{comment}/reaction', [ReactionController::class, 'reactToComment']);
    Route::delete('comments/{comment}/reaction', [ReactionController::class, 'removeCommentReaction']);

    Route::get('customers', [CustomerController::class, 'index']);
    Route::get('customers/suggestions', [CustomerController::class, 'suggestions']);
    Route::get('customers/{customer}', [CustomerController::class, 'show']);
    Route::get('customers/{customer}/reviews', [CustomerController::class, 'reviews']);
    Route::get('customers/{customer}/collection', [CustomerController::class, 'collection'])->whereNumber('customer');
    Route::get('customers/{customer}/followers', [CustomerController::class, 'followers']);
    Route::get('customers/{customer}/following', [CustomerController::class, 'following']);
    Route::put('customers/{customer}/follow', [CustomerController::class, 'follow']);
    Route::delete('customers/{customer}/follow', [CustomerController::class, 'unfollow']);

    Route::post('reports', [ReportController::class, 'store']);
});
