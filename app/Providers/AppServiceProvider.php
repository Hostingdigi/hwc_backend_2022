<?php

namespace App\Providers;

use App\Models as HWCModel;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use App\Services\PageMeta;
use App\Services\SiteLayout;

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
        View::composer('layouts.app', function ($view): void {
            // <title>, meta description / keywords and canonical link (App\Services\PageMeta)
            $metaData = app(PageMeta::class)->forRequest(request());

            // Menus, header and footer are the same for everyone: cached (App\Services\SiteLayout).
            $header = SiteLayout::header();
            $cartCount = $this->headerCartCount();

            $topBar = [
                'settings' => $header['settings'],
                'announcements' => $header['announcements'],
                'main_menus' => $header['main_menus'],
                'brands' => $header['brands'],
                'categories' => SiteLayout::categories(),
                'cart_count' => $cartCount > 0 ? $cartCount : null,
            ];

            $view->with([
                'meta' => $metaData,
                'topBar' => $topBar,
                'footerBar' => [
                    'socialMedia' => $header['social_media'],
                    'menus' => SiteLayout::footerMenus(),
                    'bottomMenus' => SiteLayout::bottomMenus(),
                ]
            ]);
        });

        // Saving one of these models directly (e.g. the catalogue sync API) also refreshes the cached
        // menus. The admin screens use bulk updates (no events): FlushSiteLayoutCache covers those.
        foreach ([HWCModel\Category::class, HWCModel\Brand::class, HWCModel\PageContent::class, HWCModel\Announcements::class,
            HWCModel\Settings::class, HWCModel\Socialmedia::class] as $model) {
            $model::saved(fn () => SiteLayout::flush());
            $model::deleted(fn () => SiteLayout::flush());
        }

        // API v1: per IP address. It was one bucket of 60 a minute shared by every app user, so one
        // visitor could block all the others. Customer and order addresses have a lower limit: GuardMobileAppApi.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        // API v2: per customer (token) or, when signed out, per IP address
        RateLimiter::for('api-v2', function (Request $request) {
            return Limit::perMinute(120)->by(optional($request->user('sanctum'))->cust_id ?: $request->ip());
        });

        // Sign-in / sign-up / password reset: slows down password guessing
        RateLimiter::for('api-v2-auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
    }

    /**
     * Number of lines in the header cart badge. One count query instead of CartServices::cartItems(),
     * which re-prices every line (dozens of queries) on every page. Like the cart page, only lines whose
     * product is still active and in stock are counted. Guests: the session cart (a plain list).
     */
    private function headerCartCount(): int
    {
        if (auth()->check()) {
            return HWCModel\CartDetail::where('user_id', auth()->id())
                ->whereIn('prod_id', HWCModel\Product::query()->select('Id')->where('ProdStatus', 1)->ofActiveBrand()->where('Quantity', '>', 0))
                ->count();
        }

        $lines = session('cartdata', []);

        return is_array($lines) ? count($lines) : 0;
    }
}
