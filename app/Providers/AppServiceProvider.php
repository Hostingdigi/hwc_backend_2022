<?php

namespace App\Providers;

use App\Models as HWCModel;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use App\Services\CartServices;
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
        View::composer('layouts.app', function($view) : void {
            $metaData = [
                'title' => 'Your Default Meta Title here',
                'description' => 'Your default meta description here',
                'keywords' => 'default, keywords, here',
                'canonical' => 0,
                'seo_url' => '',
            ];
            $selectFields = ['meta_title', 'meta_keywords', 'meta_description'];

            $seo = HWCModel\PageContent::where('UniqueKey', 'home')->select($selectFields)->first();

            if($seo) {
                $metaData['title'] = $seo->meta_title;
                $metaData['description'] = $seo->meta_description;
                $metaData['keywords'] = $seo->meta_keywords;
            }

            $actionname = Route::currentRouteAction();
            $routename = Route::currentRouteName();
            $currenturl = url()->current();
            
            $seourl = '';
            $urlarray = @explode('/', $currenturl);
            if($urlarray) {
                $seourl = end($urlarray);
                $seourl = trim(str_replace('%20', ' ', $seourl));
            }
            $metaData['seo_url'] = $seourl;
            $uniqueKeyCondition = ['UniqueKey' => $seourl];

            if(request()->is('prod/*')) {		
                
                if(!empty($seourl)) {
                    $seo = HWCModel\Product::where($uniqueKeyCondition)->select('MetaTitle', 'MetaKey', 'MetaDesc')->first();
                    if($seo) {
                        $metaData['title'] = $seo->MetaTitle;
                        $metaData['keywords'] = $seo->MetaKey;
                        $metaData['description'] = $seo->MetaDesc;
                    }
                }
                $metaData['canonical'] = 1;

            } else {
                
                if(request()->is('promotions')) {
                    $seo = HWCModel\PageContent::where('UniqueKey', 'promotions')->select($selectFields)->first();
                } elseif(request()->is('brand/*')) {
                    if(!empty($seourl)) $seo = HWCModel\Brand::where($uniqueKeyCondition)->select($selectFields)->first();				
                } elseif(request()->is('categories/*') || request()->is('category/*')) {
                    if(!empty($seourl)) $seo = HWCModel\Category::where($uniqueKeyCondition)->select($selectFields)->first();
                } elseif(str_contains((string) $actionname, '@staticpages')) { // no route (e.g. 404) => null
                    if(!empty($seourl)) $seo = HWCModel\PageContent::where($uniqueKeyCondition)->select($selectFields)->first();
                }

                if($seo) {
                    $metaData['title'] = $seo->meta_title;
                    $metaData['keywords'] = $seo->meta_keywords;
                    $metaData['description'] = $seo->meta_description;
                }
            }

            // Menus, header and footer are the same for everyone: cached (App\Services\SiteLayout).
            $header = SiteLayout::header();
            $cartCount = 0;
            
            if(auth()->check()) {
                $cartServices = new CartServices();
                $cartItems = $cartServices->cartItems();
                $cartCount = count($cartItems['cartItems']);
            } else {
                if(session()->has('cartdata')) {
                    $sessid = session()->getId(); 
                    $cartitems = session()->get('cartdata');
                    if(count($cartitems) && isset($cartitems[$sessid])) $cartCount = count($cartitems[$sessid]);
                }
            }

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

        // Carried over unchanged from Laravel 8's RouteServiceProvider. Note there is
        // no ->by(...), so this is ONE shared bucket of 60 requests/minute for the
        // whole API, not 60 per client.
        RateLimiter::for('api', function () {
            return Limit::perMinute(60);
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
}
