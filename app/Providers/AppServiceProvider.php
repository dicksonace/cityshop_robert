<?php

namespace App\Providers;

use App\Listeners\AddTransactionalMailHeaders;
use App\Models\GsmService;
use App\Models\GsmServiceField;
use App\Models\GsmServiceGroup;
use App\Models\PlaceOrderSlide;
use App\Models\ProductImage;
use App\Observers\ProductImageObserver;
use App\Services\FrpghCatalogSyncService;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ProductImage::observe(ProductImageObserver::class);

        // Keep the frpgh.net mirror in step with GSM catalog edits (one push per request, after the response).
        foreach ([GsmService::class, GsmServiceGroup::class, GsmServiceField::class, PlaceOrderSlide::class] as $model) {
            $model::saved(fn () => FrpghCatalogSyncService::queuePush());
            $model::deleted(fn () => FrpghCatalogSyncService::queuePush());
        }
        Event::listen(MessageSending::class, AddTransactionalMailHeaders::class);

        // In production the site is always served over HTTPS (behind an SSL proxy),
        // so force every generated URL — shared store links, seller invite links,
        // and emailed links — to use https instead of falling back to http.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');

            $appUrl = (string) config('app.url');
            if (str_starts_with($appUrl, 'https://')) {
                URL::forceRootUrl($appUrl);
            }
        }
    }
}
