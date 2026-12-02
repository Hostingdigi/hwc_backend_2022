<?php

use App\Models as HWCModel;

if (! function_exists('getPageNotFoundContent')) {
    function getPageNotFoundContent($key = 'page-not-found'): array
    {
        return [
            'staticPage' => HWCModel\PageContent::select('EnTitle','ChContent')->where('UniqueKey', $key)->first(),
            'bannerAds' => HWCModel\Bannerads::select('Video','ban_link','EnBanimage','ban_name')
                ->where(['ban_status' => 1, 'PageId' => $key])->orderBy('display_order')->get()
        ];
    }
}

if (! function_exists('getFavProductsIds')) {
    function getFavProductsIds(): array
    {
        if (! auth()->check()) return [];
        return HWCModel\FavouriteProducts::where('cust_id', auth()->id())
            ->pluck('prod_id')
            ->all();
    }
}

if( ! function_exists('getBanners')) {
    function getBanners($pageId): object
    {
        return HWCModel\Bannerads::select('Video','ban_link','EnBanimage', 'ban_name')->where(['PageId' => $pageId, 'ban_status' => 1])
            ->orderBy('display_order')->get();
    }
}

if( ! function_exists('listHowDoYouKnows')) {
    function listHowDoYouKnows(): array
    {
        return ['Google','Yahoo','YellowPages','Friends referral','Bing','Others'];
    }
}