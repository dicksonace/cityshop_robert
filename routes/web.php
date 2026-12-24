<?php

use App\Http\Controllers\Admin\BuyerAnnouncementController as AdminBuyerAnnouncementController;
use App\Http\Controllers\Admin\BuyerController as AdminBuyerController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\ChatOversightController as AdminChatOversightController;
use App\Http\Controllers\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\Admin\SellerAnnouncementController as AdminSellerAnnouncementController;
use App\Http\Controllers\Admin\ContentReportController as AdminContentReportController;
use App\Http\Controllers\Admin\SellerReportController as AdminSellerReportController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DisputeController as AdminDisputeController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\SellerController as AdminSellerController;
use App\Http\Controllers\Admin\SellerInviteController as AdminSellerInviteController;
use App\Http\Controllers\Admin\StoreOversightController as AdminStoreOversightController;
use App\Http\Controllers\Admin\ManualFundingSettingsController as AdminManualFundingSettingsController;
use App\Http\Controllers\Admin\ManualTopUpController as AdminManualTopUpController;
use App\Http\Controllers\Admin\PendingFundController as AdminPendingFundController;
use App\Http\Controllers\Admin\WalletFundingController as AdminWalletFundingController;
use App\Http\Controllers\Admin\WithdrawalController as AdminWithdrawalController;
use App\Http\Controllers\Admin\WithdrawalFeeSettingsController;
use App\Http\Controllers\Admin\PaystackFeeSettingsController;
use App\Http\Controllers\Admin\SmsSettingsController;
use App\Http\Controllers\WalletManualTopUpController;
use App\Http\Controllers\Chat\ConversationController as ChatConversationController;
use App\Http\Controllers\Chat\MessageController as ChatMessageController;
use App\Http\Controllers\Chat\NotificationController as ChatNotificationController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\FlutterwaveWebhookController;
use App\Http\Controllers\KorapayWebhookController;
use App\Http\Controllers\FormulaDcWebhookController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Seller\AccountController as SellerAccountController;
use App\Http\Controllers\Seller\CouponController as SellerCouponController;
use App\Http\Controllers\Seller\DashboardController as SellerDashboardController;
use App\Http\Controllers\Seller\DisputeController as SellerDisputeController;
use App\Http\Controllers\Seller\FollowerController as SellerFollowerController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\PaymentMethodController as SellerPaymentMethodController;
use App\Http\Controllers\Seller\ProductController as SellerProductController;
use App\Http\Controllers\Seller\ReviewController as SellerReviewController;
use App\Http\Controllers\Seller\StoreCustomizationController as SellerStoreCustomizationController;
use App\Http\Controllers\Seller\WalletController as SellerWalletController;
use App\Http\Controllers\Shop\AccountController;
use App\Http\Controllers\Shop\AddressController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\CheckoutSessionController;
use App\Http\Controllers\Shop\ContactController;
use App\Http\Controllers\Shop\DisputeController;
use App\Http\Controllers\Shop\FaqController;
use App\Http\Controllers\Shop\FollowingController;
use App\Http\Controllers\Shop\HomeController;
use App\Http\Controllers\Shop\ImageSearchController;
use App\Http\Controllers\Shop\InvoiceController;
use App\Http\Controllers\Shop\LegalController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Controllers\Shop\ProductController;
use App\Http\Controllers\Shop\ReviewController;
use App\Http\Controllers\Shop\SearchController;
use App\Http\Controllers\Shop\SellerReportController;
use App\Http\Controllers\Shop\StoreController;
use App\Http\Controllers\Shop\ChinaRmbController as BuyerChinaRmbController;
use App\Http\Controllers\Shop\ChinaTransferController as BuyerChinaTransferController;
use App\Http\Controllers\Shop\SellRmbController as BuyerSellRmbController;
use App\Http\Controllers\Shop\GsmToolController as BuyerGsmToolController;
use App\Http\Controllers\Shop\WalletController as BuyerWalletController;
use App\Http\Controllers\Admin\ChinaTransferController as AdminChinaTransferController;
use App\Http\Controllers\Admin\ChinaTransferSettingsController as AdminChinaTransferSettingsController;
use App\Http\Controllers\Admin\SellRmbController as AdminSellRmbController;
use App\Http\Controllers\Admin\SellRmbSettingsController as AdminSellRmbSettingsController;
use App\Http\Controllers\Admin\GsmToolController as AdminGsmToolController;
use App\Http\Controllers\Admin\FrpghController as AdminFrpghController;
use App\Http\Controllers\Shop\WishlistController;
use App\Http\Controllers\Shop\KycController;
use App\Http\Controllers\Shop\QrPaymentController;
use App\Http\Controllers\Shop\PaymentPinPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/matches-for-recent-views', [HomeController::class, 'matchesForRecentViews'])->name('home.matches-for-recent-views');
Route::get('/search', [SearchController::class, 'index'])->name('search');
Route::get('/search/suggest', [SearchController::class, 'suggest'])->name('search.suggest');
Route::get('/search/image', [ImageSearchController::class, 'create'])->name('search.image');
Route::post('/search/image', [ImageSearchController::class, 'store'])->name('search.image.store');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::post('/products/{slug}/video-play', [ProductController::class, 'recordVideoPlay'])->name('products.video-play');
Route::get('/store/{slug}', [StoreController::class, 'show'])->name('store.show');
Route::get('/app/products/{slug}', [\App\Http\Controllers\Shop\AppLinkController::class, 'product'])->name('app.products');
Route::get('/app/product/{slug}', [\App\Http\Controllers\Shop\AppLinkController::class, 'product']);
Route::get('/app/store/{slug}', [\App\Http\Controllers\Shop\AppLinkController::class, 'store'])->name('app.store');
Route::get('/app/stores/{slug}', [\App\Http\Controllers\Shop\AppLinkController::class, 'store']);
Route::get('/app/live/{slug}', [\App\Http\Controllers\Shop\AppLinkController::class, 'live'])->name('app.live');
Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\Shop\AppLinkController::class, 'assetLinks']);
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store');
Route::get('/faq', [FaqController::class, 'show'])->name('faq');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');
Route::get('/terms', [LegalController::class, 'terms'])->name('terms');

Route::post('/webhooks/paystack', [PaystackWebhookController::class, 'handle']);
Route::post('/webhooks/flutterwave', [FlutterwaveWebhookController::class, 'handle']);
Route::post('/webhooks/korapay', [KorapayWebhookController::class, 'handle']);
Route::post('/webhooks/junipay', [\App\Http\Controllers\JunipayWebhookController::class, 'handle']);
Route::middleware('signed')->group(function () {
    Route::get('/pay/junipay/{reference}', [\App\Http\Controllers\JunipayPayController::class, 'show'])->name('junipay.pay');
    Route::post('/pay/junipay/{reference}/start', [\App\Http\Controllers\JunipayPayController::class, 'start'])->middleware('throttle:10,1')->name('junipay.pay.start');
    Route::get('/pay/junipay/{reference}/status', [\App\Http\Controllers\JunipayPayController::class, 'status'])->middleware('throttle:60,1')->name('junipay.pay.status');
});
Route::post('/webhooks/formula-dc', [FormulaDcWebhookController::class, 'handle']);

Route::middleware(['auth'])->group(function () {
    Route::post('/sellers/report', [SellerReportController::class, 'store'])->name('sellers.report');

    Route::get('/cart', [CartController::class, 'index'])->middleware('buyer.shop')->name('cart.index');
    Route::post('/cart', [CartController::class, 'store'])->middleware('buyer.shop')->name('cart.store');
    Route::patch('/cart/{cartItem}', [CartController::class, 'update'])->middleware('buyer.shop')->name('cart.update');
    Route::delete('/cart/{cartItem}', [CartController::class, 'destroy'])->middleware('buyer.shop')->name('cart.destroy');

    Route::get('/checkout', [CheckoutController::class, 'index'])->middleware('buyer.shop')->name('checkout.index');
    Route::post('/checkout/apply-coupons', [CheckoutController::class, 'applyCoupons'])->middleware('buyer.shop')->name('checkout.apply-coupons');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('buyer.shop')->name('checkout.store');
    Route::get('/checkout/direct-pay', [CheckoutController::class, 'directPay'])->middleware('buyer.shop')->name('checkout.direct-pay');
    Route::post('/checkout/direct-pay/{sellerId}', [CheckoutController::class, 'submitDirectPay'])->middleware('buyer.shop')->name('checkout.direct-pay.submit');
    Route::get('/checkout/pay', [CheckoutController::class, 'paystackDraft'])->middleware('buyer.shop')->name('checkout.paystack-draft');
    Route::post('/checkout/pay/initialize', [CheckoutController::class, 'initializeDraftPayment'])->middleware('buyer.shop')->name('checkout.paystack-draft.initialize');
    Route::post('/checkout/pay/flutterwave/initialize', [CheckoutController::class, 'initializeDraftFlutterwave'])->middleware('buyer.shop')->name('checkout.flutterwave-draft.initialize');
    Route::post('/checkout/pay/korapay/initialize', [CheckoutController::class, 'initializeDraftFlutterwave'])->middleware('buyer.shop')->name('checkout.korapay-draft.initialize')->defaults('gateway', 'korapay');
    Route::post('/checkout/pay/junipay/initialize', [CheckoutController::class, 'initializeDraftFlutterwave'])->middleware('buyer.shop')->name('checkout.junipay-draft.initialize')->defaults('gateway', 'junipay');
    Route::get('/checkout/payment/{checkout}', [CheckoutController::class, 'payment'])->middleware('buyer.shop')->name('checkout.payment');
    Route::get('/checkout/callback', [CheckoutController::class, 'callback'])->middleware('buyer.shop')->name('checkout.callback');
    Route::get('/checkout/flutterwave/callback', [CheckoutController::class, 'flutterwaveCallback'])->middleware('buyer.shop')->name('checkout.flutterwave.callback');
    Route::get('/checkout/korapay/callback', [CheckoutController::class, 'flutterwaveCallback'])->middleware('buyer.shop')->name('checkout.korapay.callback')->defaults('gateway', 'korapay');
    Route::get('/checkout/junipay/callback', [CheckoutController::class, 'flutterwaveCallback'])->middleware('buyer.shop')->name('checkout.junipay.callback')->defaults('gateway', 'junipay');
    Route::post('/checkout/payment/{checkout}/initialize', [CheckoutController::class, 'initializePayment'])->middleware('buyer.shop')->name('checkout.initialize');
    Route::post('/checkout/payment/{checkout}/flutterwave/initialize', [CheckoutController::class, 'initializeFlutterwavePayment'])->middleware('buyer.shop')->name('checkout.flutterwave.initialize');
    Route::post('/checkout/payment/{checkout}/korapay/initialize', [CheckoutController::class, 'initializeFlutterwavePayment'])->middleware('buyer.shop')->name('checkout.korapay.initialize')->defaults('gateway', 'korapay');
    Route::post('/checkout/payment/{checkout}/junipay/initialize', [CheckoutController::class, 'initializeFlutterwavePayment'])->middleware('buyer.shop')->name('checkout.junipay.initialize')->defaults('gateway', 'junipay');
    Route::get('/checkouts/{checkout}', [CheckoutSessionController::class, 'show'])->name('checkouts.show');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('/orders/{order}/direct-payment', [CheckoutController::class, 'submitDirectReference'])->middleware('buyer.shop')->name('orders.direct-payment');

    Route::get('/my-orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/my-orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/my-orders/{order}/items/{orderItem}/confirm-delivery', [OrderController::class, 'confirmDelivery'])->name('orders.confirm-delivery');
    Route::post('/my-orders/{order}/reviews', [ReviewController::class, 'store'])->name('orders.reviews.store');
    Route::post('/my-orders/{order}/disputes', [DisputeController::class, 'store'])->name('orders.disputes.store');
    Route::post('/disputes/{dispute}/cancel', [DisputeController::class, 'cancel'])->name('disputes.cancel');
    Route::post('/products/{product:slug}/reviews', [ReviewController::class, 'storeForProduct'])->name('products.reviews.store');

    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('/wishlist/toggle', [WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::delete('/wishlist/{wishlist}', [WishlistController::class, 'destroy'])->name('wishlist.destroy');

    Route::get('/following', [FollowingController::class, 'index'])->middleware('buyer.shop')->name('following.index');
    Route::post('/following/toggle', [FollowingController::class, 'toggle'])->middleware('buyer.shop')->name('following.toggle');

    Route::get('/account', [AccountController::class, 'index'])->middleware('buyer.shop')->name('account.index');

    Route::get('/payment-pin', [PaymentPinPageController::class, 'edit'])->name('shop.payment-pin.edit');

    Route::get('/kyc', [KycController::class, 'index'])->name('kyc.index');
    Route::post('/kyc', [KycController::class, 'store'])->name('kyc.store');

    Route::get('/wallet/qr/receive', [QrPaymentController::class, 'receive'])->name('wallet.qr.receive');
    Route::get('/wallet/qr/pay', [QrPaymentController::class, 'pay'])->name('wallet.qr.pay');
    Route::post('/wallet/qr/resolve', [QrPaymentController::class, 'resolve'])->name('wallet.qr.resolve');
    Route::post('/wallet/qr/pay', [QrPaymentController::class, 'submitPay'])->name('wallet.qr.pay.store');

    Route::get('/addresses', [AddressController::class, 'index'])->middleware('buyer.shop')->name('addresses.index');
    Route::get('/addresses/create', [AddressController::class, 'create'])->middleware('buyer.shop')->name('addresses.create');
    Route::post('/addresses', [AddressController::class, 'store'])->middleware('buyer.shop')->name('addresses.store');
    Route::get('/addresses/{address}/edit', [AddressController::class, 'edit'])->middleware('buyer.shop')->name('addresses.edit');
    Route::put('/addresses/{address}', [AddressController::class, 'update'])->middleware('buyer.shop')->name('addresses.update');
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->middleware('buyer.shop')->name('addresses.destroy');
    Route::post('/addresses/{address}/default', [AddressController::class, 'setDefault'])->middleware('buyer.shop')->name('addresses.default');

    Route::get('/wallet', [BuyerWalletController::class, 'index'])->name('wallet.index');
    Route::post('/wallet/add-funds', [BuyerWalletController::class, 'addFunds'])->name('wallet.add-funds');
    Route::post('/wallet/add-funds/flutterwave', [BuyerWalletController::class, 'addFundsFlutterwave'])->name('wallet.add-funds.flutterwave');
    Route::post('/wallet/add-funds/korapay', [BuyerWalletController::class, 'addFundsFlutterwave'])->name('wallet.add-funds.korapay')->defaults('gateway', 'korapay');
    Route::post('/wallet/add-funds/junipay', [BuyerWalletController::class, 'addFundsFlutterwave'])->name('wallet.add-funds.junipay')->defaults('gateway', 'junipay');
    Route::get('/wallet/callback', [BuyerWalletController::class, 'callback'])->name('wallet.callback');
    Route::get('/wallet/flutterwave/callback', [BuyerWalletController::class, 'flutterwaveCallback'])->name('wallet.flutterwave.callback');
    Route::get('/wallet/korapay/callback', [BuyerWalletController::class, 'flutterwaveCallback'])->name('wallet.korapay.callback')->defaults('gateway', 'korapay');
    Route::get('/wallet/junipay/callback', [BuyerWalletController::class, 'flutterwaveCallback'])->name('wallet.junipay.callback')->defaults('gateway', 'junipay');
    Route::get('/wallet/withdraw', [BuyerWalletController::class, 'createWithdraw'])->name('wallet.withdraw.create');
    Route::post('/wallet/withdraw', [BuyerWalletController::class, 'withdraw'])->name('wallet.withdraw');
    Route::post('/wallet/withdrawal-accounts', [BuyerWalletController::class, 'storeWithdrawalAccount'])->name('wallet.withdrawal-accounts.store');
    Route::delete('/wallet/withdrawal-accounts/{withdrawalAccount}', [BuyerWalletController::class, 'destroyWithdrawalAccount'])->name('wallet.withdrawal-accounts.destroy');
    Route::get('/wallet/withdrawals/{withdrawal}', [BuyerWalletController::class, 'showWithdrawal'])->name('wallet.withdrawals.show');
    Route::get('/wallet/manual-top-up', [WalletManualTopUpController::class, 'show'])->name('wallet.manual-top-up');
    Route::post('/wallet/manual-top-up', [WalletManualTopUpController::class, 'store'])->name('wallet.manual-top-up.store');
    Route::get('/wallet/manual-top-up/{topUp}', [WalletManualTopUpController::class, 'showRequest'])->name('wallet.manual-top-up.show');
    Route::post('/wallet/manual-top-up/{topUp}/cancel', [WalletManualTopUpController::class, 'cancel'])->name('wallet.manual-top-up.cancel');
    Route::get('/wallet/china-rmb', [BuyerChinaRmbController::class, 'index'])->name('wallet.china-rmb.index');
    Route::get('/wallet/convert', [BuyerWalletController::class, 'convertForm'])->name('wallet.convert');
    Route::post('/wallet/convert/quote', [BuyerWalletController::class, 'convertQuote'])->name('wallet.convert.quote');
    Route::post('/wallet/convert', [BuyerWalletController::class, 'convert'])->name('wallet.convert.store');
    Route::get('/wallet/china-transfer', [BuyerChinaTransferController::class, 'index'])->name('wallet.china-transfer.index');
    Route::get('/wallet/china-transfer/create', [BuyerChinaTransferController::class, 'create'])->name('wallet.china-transfer.create');
    Route::post('/wallet/china-transfer', [BuyerChinaTransferController::class, 'store'])->name('wallet.china-transfer.store');
    Route::post('/wallet/china-transfer/quote', [BuyerChinaTransferController::class, 'quote'])->name('wallet.china-transfer.quote');
    Route::get('/wallet/china-transfer/{chinaTransfer}', [BuyerChinaTransferController::class, 'show'])->name('wallet.china-transfer.show');
    Route::post('/wallet/china-transfer/{chinaTransfer}/cancel', [BuyerChinaTransferController::class, 'cancel'])->name('wallet.china-transfer.cancel');
    Route::get('/wallet/sell-rmb', [BuyerSellRmbController::class, 'index'])->name('wallet.sell-rmb.index');
    Route::get('/wallet/sell-rmb/create', [BuyerSellRmbController::class, 'create'])->name('wallet.sell-rmb.create');
    Route::post('/wallet/sell-rmb', [BuyerSellRmbController::class, 'store'])->name('wallet.sell-rmb.store');
    Route::post('/wallet/sell-rmb/quote', [BuyerSellRmbController::class, 'quote'])->name('wallet.sell-rmb.quote');
    Route::get('/wallet/sell-rmb/{sellRmbTransfer}', [BuyerSellRmbController::class, 'show'])->name('wallet.sell-rmb.show');
    Route::post('/wallet/sell-rmb/{sellRmbTransfer}/proof', [BuyerSellRmbController::class, 'attachProof'])->name('wallet.sell-rmb.proof');
    Route::post('/wallet/sell-rmb/{sellRmbTransfer}/cancel', [BuyerSellRmbController::class, 'cancel'])->name('wallet.sell-rmb.cancel');

    Route::get('/gsm-tools', [BuyerGsmToolController::class, 'index'])->name('gsm-tools.index');
    Route::get('/gsm-tools/history', [BuyerGsmToolController::class, 'history'])->name('gsm-tools.history');
    Route::get('/gsm-tools/services/{gsmService}', [BuyerGsmToolController::class, 'showService'])->name('gsm-tools.services.show');
    Route::post('/gsm-tools/orders', [BuyerGsmToolController::class, 'store'])->name('gsm-tools.orders.store');
    Route::get('/gsm-tools/orders/{gsmOrder}', [BuyerGsmToolController::class, 'showOrder'])->name('gsm-tools.orders.show');
    Route::post('/gsm-tools/orders/{gsmOrder}/cancel', [BuyerGsmToolController::class, 'cancel'])->name('gsm-tools.orders.cancel');

    Route::get('/messages', [ChatConversationController::class, 'index'])->name('chat.index');
    Route::get('/messages/forward-targets', [ChatConversationController::class, 'forwardTargets'])->name('chat.forward-targets');
    Route::post('/messages', [ChatConversationController::class, 'store'])->name('chat.store');
    Route::post('/messages/groups', [ChatConversationController::class, 'storeGroup'])->name('chat.groups.store');
    Route::get('/messages/{conversation}', [ChatConversationController::class, 'show'])->name('chat.show');
    Route::delete('/messages/{conversation}', [ChatConversationController::class, 'destroy'])->name('chat.destroy');
    Route::post('/messages/{conversation}/clear', [ChatConversationController::class, 'clearHistory'])->name('chat.clear');
    Route::post('/messages/{conversation}/clear-request', [ChatConversationController::class, 'requestClearBoth'])->name('chat.clear-request');
    Route::post('/messages/{conversation}/clear-request/{clearRequest}', [ChatConversationController::class, 'respondClearBoth'])->name('chat.clear-request.respond');
    Route::get('/messages/{conversation}/search', [ChatConversationController::class, 'search'])->name('chat.search');
    Route::get('/messages/{conversation}/poll', [ChatConversationController::class, 'poll'])->name('chat.poll');
    Route::post('/messages/{conversation}/send', [ChatMessageController::class, 'store'])->name('chat.messages.store');
    Route::post('/messages/{conversation}/product', [ChatMessageController::class, 'sendProduct'])->name('chat.messages.product');
    Route::get('/messages/{conversation}/transfer', [ChatMessageController::class, 'transferMeta'])->name('chat.messages.transfer.meta');
    Route::post('/messages/{conversation}/transfer', [ChatMessageController::class, 'sendTransfer'])->name('chat.messages.transfer');
    Route::post('/messages/{conversation}/image', [ChatMessageController::class, 'uploadImage'])->name('chat.messages.image');
    Route::post('/messages/{conversation}/video', [ChatMessageController::class, 'uploadVideo'])->name('chat.messages.video');
    Route::post('/messages/{conversation}/voice', [ChatMessageController::class, 'uploadVoice'])->name('chat.messages.voice');
    Route::post('/messages/{conversation}/file', [ChatMessageController::class, 'uploadFile'])->name('chat.messages.file');
    Route::patch('/messages/{conversation}/messages/{message}', [ChatMessageController::class, 'update'])->name('chat.messages.update');
    Route::post('/messages/{conversation}/messages/{message}/react', [ChatMessageController::class, 'react'])->name('chat.messages.react');
    Route::delete('/messages/{conversation}/messages/{message}', [ChatMessageController::class, 'destroy'])->name('chat.messages.destroy');
    Route::post('/messages/{conversation}/messages/{message}/forward', [ChatMessageController::class, 'forward'])->name('chat.messages.forward');
    Route::post('/messages/{conversation}/messages/{message}/view-once', [ChatMessageController::class, 'openViewOnce'])->name('chat.messages.view-once');
    Route::get('/status', [\App\Http\Controllers\Chat\StatusController::class, 'index'])->name('chat.status.index');
    Route::post('/status', [\App\Http\Controllers\Chat\StatusController::class, 'store'])->name('chat.status.store');
    Route::post('/status/{status}/view', [\App\Http\Controllers\Chat\StatusController::class, 'view'])->name('chat.status.view');
    Route::get('/status/{status}/views', [\App\Http\Controllers\Chat\StatusController::class, 'views'])->name('chat.status.views');
    Route::delete('/status/{status}', [\App\Http\Controllers\Chat\StatusController::class, 'destroy'])->name('chat.status.destroy');
    Route::post('/messages/{conversation}/signal', [ChatMessageController::class, 'signal'])->name('chat.signal');

    Route::get('/calls/ice-servers', fn () => response()->json([
        'ice_servers' => \App\Support\IceServers::forClient(),
        'has_relay' => \App\Support\IceServers::hasRelay(),
    ]))->name('chat.ice-servers');

    Route::get('/notifications', [ChatNotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [ChatNotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [ChatNotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/notifications/counts', [ChatNotificationController::class, 'counts'])->name('notifications.counts');
});

Route::prefix('seller')->name('seller.')->middleware(['auth', 'role:seller'])->group(function () {
    Route::get('/', fn () => redirect()->route('seller.dashboard'))->name('home');
    Route::get('/pending', [SellerDashboardController::class, 'pending'])->name('pending');

    Route::middleware(['seller.approved'])->group(function () {
        Route::get('/store-setup', [SellerStoreCustomizationController::class, 'setup'])->name('store-setup');
        Route::get('/store-appearance', [SellerStoreCustomizationController::class, 'appearance'])->name('store-appearance.index');
        Route::post('/store-appearance/draft', [SellerStoreCustomizationController::class, 'updateDraft'])->name('store-appearance.draft');
        Route::post('/store-appearance/publish', [SellerStoreCustomizationController::class, 'publish'])->name('store-appearance.publish');
        Route::post('/store-appearance/reset', [SellerStoreCustomizationController::class, 'reset'])->name('store-appearance.reset');
        Route::post('/store-appearance/complete-setup', [SellerStoreCustomizationController::class, 'completeSetup'])->name('store-appearance.complete-setup');

        Route::middleware(['seller.store-setup'])->group(function () {
            Route::get('/dashboard', [SellerDashboardController::class, 'index'])->name('dashboard');
            Route::get('/activation', [\App\Http\Controllers\Seller\ActivationController::class, 'show'])->name('activation.show');
            Route::post('/activation/pay', [\App\Http\Controllers\Seller\ActivationController::class, 'pay'])->name('activation.pay');
            Route::get('/account', [SellerAccountController::class, 'index'])->name('account');
            Route::post('/account/order-sms', [SellerAccountController::class, 'updateOrderSms'])->name('account.order-sms');
            Route::get('/livestream', [\App\Http\Controllers\Seller\LivestreamController::class, 'show'])->name('livestream');
            Route::post('/livestream/start', [\App\Http\Controllers\Seller\LivestreamController::class, 'start'])->name('livestream.start');
            Route::post('/livestream/heartbeat', [\App\Http\Controllers\Seller\LivestreamController::class, 'heartbeat'])->name('livestream.heartbeat');
            Route::post('/livestream/end', [\App\Http\Controllers\Seller\LivestreamController::class, 'end'])->name('livestream.end');

            Route::get('/products', [SellerProductController::class, 'index'])->name('products.index');
            Route::get('/products/create', [SellerProductController::class, 'create'])->name('products.create');
            Route::post('/products', [SellerProductController::class, 'store'])->name('products.store');
            Route::post('/products/bulk', [SellerProductController::class, 'bulk'])->name('products.bulk');
            Route::get('/products/{product}/edit', [SellerProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [SellerProductController::class, 'update'])->name('products.update');
            Route::delete('/products/{product}', [SellerProductController::class, 'destroy'])->name('products.destroy');
            Route::post('/products/{product}/duplicate', [SellerProductController::class, 'duplicate'])->name('products.duplicate');
            Route::patch('/products/{product}/visibility', [SellerProductController::class, 'toggleVisibility'])->name('products.visibility');
            Route::get('/products/{product}/analytics', [SellerProductController::class, 'analytics'])->name('products.analytics');
            Route::get('/products/{product}/reviews', [SellerProductController::class, 'reviews'])->name('products.reviews');

            Route::get('/promotions', [SellerCouponController::class, 'index'])->name('promotions.index');
            Route::post('/promotions', [SellerCouponController::class, 'store'])->name('promotions.store');
            Route::patch('/promotions/{coupon}', [SellerCouponController::class, 'update'])->name('promotions.update');
            Route::delete('/promotions/{coupon}', [SellerCouponController::class, 'destroy'])->name('promotions.destroy');

            Route::get('/reviews', [SellerReviewController::class, 'index'])->name('reviews.index');
            Route::post('/reviews/{review}/reply', [SellerReviewController::class, 'reply'])->name('reviews.reply');
            Route::get('/followers', [SellerFollowerController::class, 'index'])->name('followers.index');

            Route::get('/orders', [SellerOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/stage/{stage}', [SellerOrderController::class, 'stage'])->name('orders.stage');
            Route::get('/orders/{orderItem}', [SellerOrderController::class, 'show'])->name('orders.show');
            Route::get('/orders/{orderItem}/print', [SellerOrderController::class, 'print'])->name('orders.print');
            Route::get('/orders/{orderItem}/pdf', [SellerOrderController::class, 'pdf'])->name('orders.pdf');
            Route::match(['patch', 'post'], '/orders/{orderItem}', [SellerOrderController::class, 'update'])->name('orders.update');
            Route::post('/orders/{orderItem}/reject', [SellerOrderController::class, 'reject'])->name('orders.reject');

            Route::get('/refunds', [SellerDisputeController::class, 'index'])->name('refunds.index');

            Route::get('/wallet', [SellerWalletController::class, 'index'])->name('wallet');
            Route::get('/wallet/transactions', [SellerWalletController::class, 'transactions'])->name('wallet.transactions');
            Route::get('/wallet/transactions/{transaction}', [SellerWalletController::class, 'showTransaction'])->name('wallet.transactions.show');
            Route::get('/wallet/withdrawals', [SellerWalletController::class, 'withdrawals'])->name('wallet.withdrawals');
            Route::get('/wallet/withdrawals/{withdrawal}', [SellerWalletController::class, 'showWithdrawal'])->name('wallet.withdrawals.show');
            Route::post('/wallet/withdraw', [SellerWalletController::class, 'withdraw'])->name('wallet.withdraw');
            Route::post('/wallet/add-funds', [SellerWalletController::class, 'addFunds'])->name('wallet.add-funds');
            Route::post('/wallet/add-funds/flutterwave', [SellerWalletController::class, 'addFundsFlutterwave'])->name('wallet.add-funds.flutterwave');
            Route::post('/wallet/add-funds/korapay', [SellerWalletController::class, 'addFundsFlutterwave'])->name('wallet.add-funds.korapay')->defaults('gateway', 'korapay');
            Route::post('/wallet/add-funds/junipay', [SellerWalletController::class, 'addFundsFlutterwave'])->name('wallet.add-funds.junipay')->defaults('gateway', 'junipay');
            Route::get('/wallet/callback', [SellerWalletController::class, 'callback'])->name('wallet.callback');
            Route::get('/wallet/flutterwave/callback', [SellerWalletController::class, 'flutterwaveCallback'])->name('wallet.flutterwave.callback');
            Route::get('/wallet/korapay/callback', [SellerWalletController::class, 'flutterwaveCallback'])->name('wallet.korapay.callback')->defaults('gateway', 'korapay');
            Route::get('/wallet/junipay/callback', [SellerWalletController::class, 'flutterwaveCallback'])->name('wallet.junipay.callback')->defaults('gateway', 'junipay');
            Route::post('/wallet/payout-methods', [SellerWalletController::class, 'storePayoutMethod'])->name('wallet.payout-methods.store');
            Route::delete('/wallet/payout-methods/{payoutMethod}', [SellerWalletController::class, 'destroyPayoutMethod'])->name('wallet.payout-methods.destroy');
            Route::get('/wallet/manual-top-up', [WalletManualTopUpController::class, 'show'])->name('wallet.manual-top-up');
            Route::post('/wallet/manual-top-up', [WalletManualTopUpController::class, 'store'])->name('wallet.manual-top-up.store');
            Route::get('/wallet/manual-top-up/{topUp}', [WalletManualTopUpController::class, 'showRequest'])->name('wallet.manual-top-up.show');
            Route::post('/wallet/manual-top-up/{topUp}/cancel', [WalletManualTopUpController::class, 'cancel'])->name('wallet.manual-top-up.cancel');

            Route::get('/payment-methods', [SellerPaymentMethodController::class, 'index'])->name('payment-methods.index');
            Route::post('/payment-methods/settings', [SellerPaymentMethodController::class, 'updateSettings'])->name('payment-methods.settings');
            Route::post('/payment-methods', [SellerPaymentMethodController::class, 'store'])->name('payment-methods.store');
            Route::delete('/payment-methods/{method}', [SellerPaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');
            Route::post('/orders/{order}/confirm-direct-payment', [SellerPaymentMethodController::class, 'confirmDirectPayment'])->name('orders.confirm-direct-payment');
            Route::post('/orders/{order}/reject-direct-payment', [SellerPaymentMethodController::class, 'rejectDirectPayment'])->name('orders.reject-direct-payment');
        });
    });
});

Route::prefix('admin24')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('home');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/sellers', [AdminSellerController::class, 'index'])->name('sellers.index');
    Route::get('/sellers/{seller}', [AdminSellerController::class, 'show'])->name('sellers.show');
    Route::patch('/sellers/{seller}/profile', [AdminSellerController::class, 'updateProfile'])->name('sellers.update-profile');
    Route::post('/sellers/{seller}/activation/prompt', [AdminSellerController::class, 'promptActivation'])->name('sellers.activation.prompt');
    Route::post('/sellers/{seller}/activation/waive', [AdminSellerController::class, 'waiveActivation'])->name('sellers.activation.waive');
    Route::post('/sellers/{seller}/activation/end', [AdminSellerController::class, 'endActivation'])->name('sellers.activation.end');
    Route::post('/sellers/{seller}/approve', [AdminSellerController::class, 'approve'])->name('sellers.approve');
    Route::post('/sellers/{seller}/reject', [AdminSellerController::class, 'reject'])->name('sellers.reject');
    Route::post('/sellers/{seller}/block', [AdminSellerController::class, 'block'])->name('sellers.block');
    Route::post('/sellers/{seller}/unblock', [AdminSellerController::class, 'unblock'])->name('sellers.unblock');
    Route::post('/sellers/{seller}/china-rmb', [AdminSellerController::class, 'setChinaRmb'])->name('sellers.china-rmb');
    Route::post('/sellers/{seller}/gsm-tools', [AdminSellerController::class, 'setGsmTools'])->name('sellers.gsm-tools');
    Route::post('/sellers/{seller}/withdrawal-restriction', [AdminSellerController::class, 'setWithdrawalRestriction'])->name('sellers.withdrawal-restriction');
    Route::delete('/sellers/{seller}', [AdminSellerController::class, 'destroy'])->name('sellers.destroy');
    Route::post('/sellers/{seller}/payment-methods/{method}/disable', [AdminSellerController::class, 'disablePaymentMethod'])->name('sellers.payment-methods.disable');
    Route::post('/sellers/{seller}/payment-methods/{method}/enable', [AdminSellerController::class, 'enablePaymentMethod'])->name('sellers.payment-methods.enable');
    Route::post('/sellers/{seller}/payment-methods/unlock', [AdminSellerController::class, 'unlockPaymentMethods'])->name('sellers.payment-methods.unlock');
    Route::post('/sellers/{seller}/resend-invite', [AdminSellerInviteController::class, 'resendForSeller'])->name('sellers.resend-invite');

    Route::get('/seller-invites', [AdminSellerInviteController::class, 'index'])->name('seller-invites.index');
    Route::post('/seller-invites', [AdminSellerInviteController::class, 'store'])->name('seller-invites.store');

    Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
    Route::post('/products/{product}/approve', [AdminProductController::class, 'approve'])->name('products.approve');
    Route::post('/products/{product}/reject', [AdminProductController::class, 'reject'])->name('products.reject');
    Route::post('/products/{product}/hide', [AdminProductController::class, 'hide'])->name('products.hide');

    Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');

    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/unprocessed', [AdminOrderController::class, 'unprocessed'])->name('orders.unprocessed');
    Route::post('/orders/items/{orderItem}/cancel-unprocessed', [AdminOrderController::class, 'cancelUnprocessed'])->name('orders.unprocessed.cancel');
    Route::get('/orders/awaiting-direct', [AdminOrderController::class, 'awaitingDirectPayment'])->name('orders.awaiting-direct');
    Route::get('/orders/confirm-delivery', [AdminOrderController::class, 'awaitingConfirmation'])->name('orders.confirm-delivery');
    Route::post('/orders/items/{orderItem}/confirm-delivery', [AdminOrderController::class, 'confirmDelivery'])->name('orders.confirm-delivery.store');
    Route::get('/orders/cancellations', [AdminOrderController::class, 'cancellations'])->name('orders.cancellations');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');

    Route::get('/withdrawals', [AdminWithdrawalController::class, 'index'])->name('withdrawals.index');
    Route::post('/withdrawals/{withdrawal}/start', [AdminWithdrawalController::class, 'start'])->name('withdrawals.start');
    Route::post('/withdrawals/{withdrawal}/junipay', [AdminWithdrawalController::class, 'junipay'])->name('withdrawals.junipay');
    Route::post('/withdrawals/{withdrawal}/approve', [AdminWithdrawalController::class, 'approve'])->name('withdrawals.approve');
    Route::post('/withdrawals/{withdrawal}/reject', [AdminWithdrawalController::class, 'reject'])->name('withdrawals.reject');

    Route::get('/wallet-funding', [AdminWalletFundingController::class, 'index'])->name('wallet-funding.index');
    Route::post('/wallet-funding', [AdminWalletFundingController::class, 'store'])->name('wallet-funding.store');
    Route::get('/rmb-ops/conversions', [\App\Http\Controllers\Admin\RmbOpsController::class, 'conversions'])->name('rmb-ops.conversions');
    Route::get('/rmb-ops/reconciliation', [\App\Http\Controllers\Admin\RmbOpsController::class, 'reconciliation'])->name('rmb-ops.reconciliation');
    Route::get('/rmb-ops/rate-history', [\App\Http\Controllers\Admin\RmbOpsController::class, 'rateHistory'])->name('rmb-ops.rate-history');
    Route::get('/transactions', [\App\Http\Controllers\Admin\TransactionController::class, 'index'])->name('transactions.index');
    Route::get('/korapay-payments', [\App\Http\Controllers\Admin\KorapayPaymentController::class, 'index'])->name('korapay-payments.index');
    Route::post('/korapay-payments/{korapayPayment}/recheck', [\App\Http\Controllers\Admin\KorapayPaymentController::class, 'recheck'])->name('korapay-payments.recheck');

    Route::get('/withdrawal-fees/settings', [WithdrawalFeeSettingsController::class, 'edit'])->name('withdrawal-fees.settings');
    Route::post('/withdrawal-fees/settings', [WithdrawalFeeSettingsController::class, 'update'])->name('withdrawal-fees.settings.update');
    Route::get('/paystack-fees/settings', [PaystackFeeSettingsController::class, 'edit'])->name('paystack-fees.settings');
    Route::post('/paystack-fees/settings', [PaystackFeeSettingsController::class, 'update'])->name('paystack-fees.settings.update');
    Route::post('/paystack-fees/lock', [PaystackFeeSettingsController::class, 'updateLock'])->name('paystack-fees.lock.update');
    Route::post('/flutterwave/lock', [PaystackFeeSettingsController::class, 'updateFlutterwaveLock'])->name('flutterwave.lock.update');
    Route::post('/korapay/lock', [PaystackFeeSettingsController::class, 'updateKorapayLock'])->name('korapay.lock.update');
    Route::post('/flutterwave/keys', [PaystackFeeSettingsController::class, 'updateFlutterwaveKeys'])->name('flutterwave.keys.update');
    Route::post('/korapay/keys', [PaystackFeeSettingsController::class, 'updateKorapayKeys'])->name('korapay.keys.update');
    Route::post('/flutterwave/keys/verify', [PaystackFeeSettingsController::class, 'verifyFlutterwaveKeys'])->name('flutterwave.keys.verify');
    Route::post('/korapay/keys/verify', [PaystackFeeSettingsController::class, 'verifyKorapayKeys'])->name('korapay.keys.verify');
    Route::post('/flutterwave/keys/clear', [PaystackFeeSettingsController::class, 'clearFlutterwaveKeys'])->name('flutterwave.keys.clear');
    Route::post('/korapay/keys/clear', [PaystackFeeSettingsController::class, 'clearKorapayKeys'])->name('korapay.keys.clear');
    Route::post('/junipay/settings', [\App\Http\Controllers\Admin\JunipaySettingsController::class, 'update'])->name('junipay.settings.update');
    Route::post('/junipay/keys', [\App\Http\Controllers\Admin\JunipaySettingsController::class, 'updateKeys'])->name('junipay.keys.update');
    Route::post('/junipay/keys/verify', [\App\Http\Controllers\Admin\JunipaySettingsController::class, 'verifyKeys'])->name('junipay.keys.verify');
    Route::post('/junipay/keys/clear', [\App\Http\Controllers\Admin\JunipaySettingsController::class, 'clearKeys'])->name('junipay.keys.clear');
    Route::get('/china-transfers', [AdminChinaTransferController::class, 'index'])->name('china-transfers.index');
    Route::get('/china-transfers/{chinaTransfer}', [AdminChinaTransferController::class, 'show'])->name('china-transfers.show');
    Route::post('/china-transfers/{chinaTransfer}/verify', [AdminChinaTransferController::class, 'verify'])->name('china-transfers.verify');
    Route::post('/china-transfers/{chinaTransfer}/reject', [AdminChinaTransferController::class, 'reject'])->name('china-transfers.reject');
    Route::post('/china-transfers/{chinaTransfer}/process', [AdminChinaTransferController::class, 'process'])->name('china-transfers.process');
    Route::post('/china-transfers/{chinaTransfer}/sent', [AdminChinaTransferController::class, 'markSent'])->name('china-transfers.sent');
    Route::post('/china-transfers/{chinaTransfer}/complete', [AdminChinaTransferController::class, 'complete'])->name('china-transfers.complete');
    Route::post('/china-transfers/{chinaTransfer}/complete-with-proof', [AdminChinaTransferController::class, 'completeWithProof'])->name('china-transfers.complete-with-proof');
    Route::post('/china-transfers/{chinaTransfer}/fail', [AdminChinaTransferController::class, 'fail'])->name('china-transfers.fail');
    Route::post('/china-transfers/{chinaTransfer}/cancel', [AdminChinaTransferController::class, 'cancel'])->name('china-transfers.cancel');
    Route::post('/china-transfers/{chinaTransfer}/note', [AdminChinaTransferController::class, 'note'])->name('china-transfers.note');
    Route::get('/china-transfer/settings', [AdminChinaTransferSettingsController::class, 'edit'])->name('china-transfer.settings');
    Route::post('/china-transfer/settings', [AdminChinaTransferSettingsController::class, 'updateSettings'])->name('china-transfer.settings.update');
    Route::post('/china-rmb/access', [AdminChinaTransferSettingsController::class, 'updateChinaRmbAccess'])->name('china-rmb.access');
    Route::post('/china-transfer/rates', [AdminChinaTransferSettingsController::class, 'publishRate'])->name('china-transfer.rates.store');
    Route::post('/china-transfer/methods', [AdminChinaTransferSettingsController::class, 'storeMethod'])->name('china-transfer.methods.store');
    Route::post('/china-transfer/methods/{method}', [AdminChinaTransferSettingsController::class, 'updateMethod'])->name('china-transfer.methods.update');
    Route::post('/china-transfer/methods/{method}/deactivate', [AdminChinaTransferSettingsController::class, 'destroyMethod'])->name('china-transfer.methods.destroy');
    Route::post('/china-transfer/fields', [AdminChinaTransferSettingsController::class, 'storeField'])->name('china-transfer.fields.store');
    Route::post('/china-transfer/fields/{field}', [AdminChinaTransferSettingsController::class, 'updateField'])->name('china-transfer.fields.update');
    Route::post('/china-transfer/fields/{field}/deactivate', [AdminChinaTransferSettingsController::class, 'destroyField'])->name('china-transfer.fields.destroy');

    Route::get('/gsm-tools', [AdminGsmToolController::class, 'index'])->name('gsm-tools.index');
    Route::post('/gsm-tools/access', [AdminGsmToolController::class, 'setAccess'])->name('gsm-tools.access');
    Route::get('/gsm-tools/slides', [AdminGsmToolController::class, 'slides'])->name('gsm-tools.slides');
    Route::post('/gsm-tools/slides', [AdminGsmToolController::class, 'storeSlide'])->name('gsm-tools.slides.store');
    Route::post('/gsm-tools/slides/{placeOrderSlide}/active', [AdminGsmToolController::class, 'setSlideActive'])->name('gsm-tools.slides.active');
    Route::delete('/gsm-tools/slides/{placeOrderSlide}', [AdminGsmToolController::class, 'destroySlide'])->name('gsm-tools.slides.destroy');
    Route::get('/gsm-tools/services', [AdminGsmToolController::class, 'services'])->name('gsm-tools.services');
    Route::post('/gsm-tools/services', [AdminGsmToolController::class, 'storeService'])->name('gsm-tools.services.store');
    Route::post('/gsm-tools/services/{gsmService}', [AdminGsmToolController::class, 'updateService'])->name('gsm-tools.services.update');
    Route::post('/gsm-tools/services/{gsmService}/active', [AdminGsmToolController::class, 'setServiceActive'])->name('gsm-tools.services.active');
    Route::delete('/gsm-tools/services/{gsmService}', [AdminGsmToolController::class, 'destroyService'])->name('gsm-tools.services.destroy');
    Route::post('/gsm-tools/groups', [AdminGsmToolController::class, 'storeGroup'])->name('gsm-tools.groups.store');
    Route::post('/gsm-tools/groups/{gsmServiceGroup}', [AdminGsmToolController::class, 'updateGroup'])->name('gsm-tools.groups.update');
    Route::delete('/gsm-tools/groups/{gsmServiceGroup}', [AdminGsmToolController::class, 'destroyGroup'])->name('gsm-tools.groups.destroy');
    Route::get('/gsm-tools/{gsmOrder}', [AdminGsmToolController::class, 'show'])->name('gsm-tools.show');
    Route::post('/gsm-tools/{gsmOrder}/process', [AdminGsmToolController::class, 'process'])->name('gsm-tools.process');
    Route::post('/gsm-tools/{gsmOrder}/reply', [AdminGsmToolController::class, 'reply'])->name('gsm-tools.reply');
    Route::post('/gsm-tools/{gsmOrder}/complete', [AdminGsmToolController::class, 'complete'])->name('gsm-tools.complete');
    Route::post('/gsm-tools/{gsmOrder}/fail', [AdminGsmToolController::class, 'fail'])->name('gsm-tools.fail');
    Route::post('/gsm-tools/{gsmOrder}/cancel', [AdminGsmToolController::class, 'cancel'])->name('gsm-tools.cancel');

    // FRPGH (frpgh.com) — customers, wallets, orders and payments managed over its admin API.
    Route::prefix('frpgh')->name('frpgh.')->controller(AdminFrpghController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/users', 'users')->name('users');
        Route::get('/users/{id}', 'user')->whereNumber('id')->name('users.show');
        Route::post('/users/{id}/status', 'userStatus')->whereNumber('id')->name('users.status');
        Route::post('/users/{id}/adjust', 'userAdjust')->whereNumber('id')->name('users.adjust');
        Route::post('/users/{id}/delete', 'userDelete')->whereNumber('id')->name('users.delete');
        Route::post('/users/{id}/2fa-off', 'userTwoFactorOff')->whereNumber('id')->name('users.2fa-off');
        Route::post('/users/{id}/pin-reset', 'userPinReset')->whereNumber('id')->name('users.pin-reset');
        Route::get('/legacy', 'legacy')->name('legacy');
        Route::post('/legacy/import', 'legacyImport')->name('legacy.import');
        Route::get('/funding', 'funding')->name('funding');
        Route::get('/funding/{id}/proof', 'fundingProof')->whereNumber('id')->name('funding.proof');
        Route::post('/funding/{id}/{action}', 'fundingAction')->whereNumber('id')->whereIn('action', ['approve', 'reject'])->name('funding.action');
        Route::get('/orders', 'orders')->name('orders');
        Route::get('/orders/{id}', 'order')->whereNumber('id')->name('orders.show');
        Route::post('/orders/{id}/{action}', 'orderAction')->whereNumber('id')->whereIn('action', ['processing', 'complete', 'reject'])->name('orders.action');
        Route::get('/payments', 'payments')->name('payments');
        Route::post('/payments/{id}/recheck', 'recheck')->whereNumber('id')->name('payments.recheck');
        Route::get('/catalog', 'catalog')->name('catalog');
        Route::post('/catalog/visibility', 'catalogVisibility')->name('catalog.visibility');
        Route::post('/catalog/sync', 'catalogSync')->name('catalog.sync');
        Route::get('/settings', 'settings')->name('settings');
        Route::post('/settings', 'settingsUpdate')->name('settings.update');
        Route::post('/settings/import', 'settingsImport')->name('settings.import');
        Route::post('/settings/test/{what}', 'settingsTest')->whereIn('what', ['sms', 'junipay'])->name('settings.test');
    });

    Route::get('/sell-rmb', [AdminSellRmbController::class, 'index'])->name('sell-rmb.index');
    Route::get('/sell-rmb/{sellRmbTransfer}', [AdminSellRmbController::class, 'show'])->name('sell-rmb.show');
    Route::post('/sell-rmb/{sellRmbTransfer}/verify', [AdminSellRmbController::class, 'verify'])->name('sell-rmb.verify');
    Route::post('/sell-rmb/{sellRmbTransfer}/received', [AdminSellRmbController::class, 'received'])->name('sell-rmb.received');
    Route::post('/sell-rmb/{sellRmbTransfer}/process', [AdminSellRmbController::class, 'process'])->name('sell-rmb.process');
    Route::post('/sell-rmb/{sellRmbTransfer}/mark-processing', [AdminSellRmbController::class, 'markProcessing'])->name('sell-rmb.mark-processing');
    Route::post('/sell-rmb/{sellRmbTransfer}/approve-payout', [AdminSellRmbController::class, 'approvePayout'])->name('sell-rmb.approve-payout');
    Route::post('/sell-rmb/{sellRmbTransfer}/paid', [AdminSellRmbController::class, 'paid'])->name('sell-rmb.paid');
    Route::post('/sell-rmb/{sellRmbTransfer}/complete', [AdminSellRmbController::class, 'complete'])->name('sell-rmb.complete');
    Route::post('/sell-rmb/{sellRmbTransfer}/complete-with-proof', [AdminSellRmbController::class, 'completeWithProof'])->name('sell-rmb.complete-with-proof');
    Route::post('/sell-rmb/{sellRmbTransfer}/reject', [AdminSellRmbController::class, 'reject'])->name('sell-rmb.reject');
    Route::post('/sell-rmb/{sellRmbTransfer}/fail', [AdminSellRmbController::class, 'fail'])->name('sell-rmb.fail');
    Route::post('/sell-rmb/{sellRmbTransfer}/cancel', [AdminSellRmbController::class, 'cancel'])->name('sell-rmb.cancel');
    Route::post('/sell-rmb/{sellRmbTransfer}/note', [AdminSellRmbController::class, 'note'])->name('sell-rmb.note');
    Route::get('/sell-rmb-settings', [AdminSellRmbSettingsController::class, 'edit'])->name('sell-rmb.settings');
    Route::post('/sell-rmb-settings', [AdminSellRmbSettingsController::class, 'updateSettings'])->name('sell-rmb.settings.update');
    Route::post('/sell-rmb/rates', [AdminSellRmbSettingsController::class, 'publishRate'])->name('sell-rmb.rates.store');
    Route::post('/sell-rmb/methods', [AdminSellRmbSettingsController::class, 'storeMethod'])->name('sell-rmb.methods.store');
    Route::post('/sell-rmb/methods/{method}', [AdminSellRmbSettingsController::class, 'updateMethod'])->name('sell-rmb.methods.update');
    Route::post('/sell-rmb/methods/{method}/qr', [AdminSellRmbSettingsController::class, 'replaceMethodQr'])->name('sell-rmb.methods.qr');
    Route::post('/sell-rmb/methods/{method}/deactivate', [AdminSellRmbSettingsController::class, 'destroyMethod'])->name('sell-rmb.methods.destroy');
    Route::post('/sell-rmb/fields', [AdminSellRmbSettingsController::class, 'storeField'])->name('sell-rmb.fields.store');
    Route::post('/sell-rmb/fields/{field}', [AdminSellRmbSettingsController::class, 'updateField'])->name('sell-rmb.fields.update');
    Route::post('/sell-rmb/fields/{field}/deactivate', [AdminSellRmbSettingsController::class, 'destroyField'])->name('sell-rmb.fields.destroy');
    Route::get('/sms/settings', [SmsSettingsController::class, 'edit'])->name('sms.settings');
    Route::post('/sms/settings', [SmsSettingsController::class, 'update'])->name('sms.settings.update');
    Route::get('/manual-funding/settings', [AdminManualFundingSettingsController::class, 'edit'])->name('manual-funding.settings');
    Route::post('/manual-funding/settings', [AdminManualFundingSettingsController::class, 'update'])->name('manual-funding.settings.update');
    Route::get('/manual-top-ups', [AdminManualTopUpController::class, 'index'])->name('manual-top-ups.index');
    Route::post('/manual-top-ups/{topUp}/approve', [AdminManualTopUpController::class, 'approve'])->name('manual-top-ups.approve');
    Route::post('/manual-top-ups/{topUp}/reject', [AdminManualTopUpController::class, 'reject'])->name('manual-top-ups.reject');
    Route::post('/manual-top-ups/{topUp}/amount', [AdminManualTopUpController::class, 'updateAmount'])->name('manual-top-ups.amount');

    Route::get('/pending-funds', [AdminPendingFundController::class, 'index'])->name('pending-funds.index');
    Route::post('/pending-funds/{orderItem}/approve', [AdminPendingFundController::class, 'approve'])->name('pending-funds.approve');
    Route::post('/pending-funds/{orderItem}/reject', [AdminPendingFundController::class, 'reject'])->name('pending-funds.reject');

    Route::get('/disputes', [AdminDisputeController::class, 'index'])->name('disputes.index');
    Route::post('/disputes/{dispute}/review', [AdminDisputeController::class, 'review'])->name('disputes.review');
    Route::post('/disputes/{dispute}/resolve', [AdminDisputeController::class, 'resolve'])->name('disputes.resolve');

    Route::get('/contact-messages', [AdminContactMessageController::class, 'index'])->name('contact-messages.index');
    Route::patch('/contact-messages/{contactMessage}/read', [AdminContactMessageController::class, 'markRead'])->name('contact-messages.read');

    Route::get('/announcements', [AdminSellerAnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/create', [AdminSellerAnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('/announcements', [AdminSellerAnnouncementController::class, 'store'])->name('announcements.store');

    Route::get('/buyer-announcements', [AdminBuyerAnnouncementController::class, 'index'])->name('buyer-announcements.index');
    Route::get('/buyer-announcements/create', [AdminBuyerAnnouncementController::class, 'create'])->name('buyer-announcements.create');
    Route::post('/buyer-announcements', [AdminBuyerAnnouncementController::class, 'store'])->name('buyer-announcements.store');

    Route::get('/buyers', [AdminBuyerController::class, 'index'])->name('buyers.index');
    Route::get('/buyers/{buyer}', [AdminBuyerController::class, 'show'])->name('buyers.show');
    Route::patch('/buyers/{buyer}', [AdminBuyerController::class, 'update'])->name('buyers.update');
    Route::post('/buyers/{buyer}/block', [AdminBuyerController::class, 'block'])->name('buyers.block');
    Route::post('/buyers/{buyer}/unblock', [AdminBuyerController::class, 'unblock'])->name('buyers.unblock');
    Route::post('/buyers/{buyer}/china-rmb', [AdminBuyerController::class, 'setChinaRmb'])->name('buyers.china-rmb');
    Route::post('/buyers/{buyer}/gsm-tools', [AdminBuyerController::class, 'setGsmTools'])->name('buyers.gsm-tools');
    Route::post('/buyers/{buyer}/withdrawal-restriction', [AdminBuyerController::class, 'setWithdrawalRestriction'])->name('buyers.withdrawal-restriction');
    Route::delete('/buyers/{buyer}', [AdminBuyerController::class, 'destroy'])->name('buyers.destroy');

    Route::get('/chats', [AdminChatOversightController::class, 'index'])->name('chats.index');
    Route::get('/chats/{conversation}', [AdminChatOversightController::class, 'show'])->name('chats.show');

    Route::get('/seller-reports', [AdminSellerReportController::class, 'index'])->name('seller-reports.index');
    Route::patch('/seller-reports/{report}', [AdminSellerReportController::class, 'update'])->name('seller-reports.update');
    Route::get('/content-reports', [AdminContentReportController::class, 'index'])->name('content-reports.index');
    Route::patch('/content-reports/{contentReport}', [AdminContentReportController::class, 'update'])->name('content-reports.update');

    Route::get('/stores', [AdminStoreOversightController::class, 'index'])->name('stores.index');
    Route::get('/stores/{seller}', [AdminStoreOversightController::class, 'show'])->name('stores.show');
    Route::post('/stores/{seller}/products/bulk', [AdminStoreOversightController::class, 'bulkProducts'])->name('stores.products.bulk');
    Route::post('/stores/{seller}/products/{product}/hide', [AdminStoreOversightController::class, 'hideProduct'])->name('stores.products.hide');
    Route::post('/stores/{seller}/products/{product}/approve', [AdminStoreOversightController::class, 'approveProduct'])->name('stores.products.approve');
    Route::delete('/stores/{seller}/products/{product}', [AdminStoreOversightController::class, 'destroyProduct'])->name('stores.products.destroy');
    Route::post('/stores/{seller}/products/{product}/restore', [AdminStoreOversightController::class, 'restoreProduct'])->name('stores.products.restore');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
