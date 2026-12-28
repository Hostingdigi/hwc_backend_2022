<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'index']);
    // 5 attempts a minute per IP, against password guessing
    // Failed logins are limited per username in AdminController (shown on the form); this only caps total posts per IP
    Route::post('verifylogin', [AdminController::class, 'verifylogin'])->middleware('throttle:20,1');
    Route::get('/logout', [AdminController::class, 'logout']);

    Route::name('admin.')->middleware(['admin.session', 'admin.module'])->group(function () {

        Route::get('/dashboard', [AdminController::class, 'dashboard']);

        // Clear caches from the browser: /admin/clear/cache, route, config, view or all
        Route::get('clear/{type}', Admin\ClearCacheController::class)->whereIn('type', array_keys(Admin\ClearCacheController::COMMANDS));

        Route::resource('country', Admin\CountryController::class);
        Route::post('country/{id}/destroy', [Admin\CountryController::class, 'destroy']);
        Route::post('country/{id}/{status}/updatestatus', [Admin\CountryController::class, 'updatestatus']);

        // Category Shipping Charges (module 29): same URLs as before
        Route::prefix('category/shipping-charges')
            ->group(function () {
                Route::get('/', [Admin\CategoryShippingChargeController::class, 'index']);
                Route::get('create', [Admin\CategoryShippingChargeController::class, 'create']);
                Route::post('save', [Admin\CategoryShippingChargeController::class, 'store']);
                Route::get('edit/{id}', [Admin\CategoryShippingChargeController::class, 'edit']);
                Route::post('update', [Admin\CategoryShippingChargeController::class, 'update']);
                Route::post('delete/{id}', [Admin\CategoryShippingChargeController::class, 'destroy']);
            });

        Route::resource('/category', Admin\CategoryController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('/category/{id}/destroy', [Admin\CategoryController::class, 'destroy']);
        Route::post('/category/{id}/{status}/updatestatus', [Admin\CategoryController::class, 'updatestatus']);
        Route::post('/category/bulkupdate', [Admin\CategoryController::class, 'bulkupdate']);

        Route::resource('brands', Admin\BrandController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('brands/{id}/destroy', [Admin\BrandController::class, 'destroy']);
        Route::post('brands/{id}/{status}/updatestatus', [Admin\BrandController::class, 'updatestatus']);
        Route::post('brands/bulkupdate', [Admin\BrandController::class, 'bulkupdate']);
        Route::get('brands/{brandid}/groupprice', [Admin\BrandController::class, 'groupprice']);
        Route::post('brands/addgroupprice', [Admin\BrandController::class, 'addgroupprice']);

        Route::get('brands/groupprice/{id}/{brandid}/editgroupprice', [Admin\BrandController::class, 'editgroupprice']);
        Route::post('brands/updategroupprice', [Admin\BrandController::class, 'updategroupprice']);
        Route::post('brands/groupprice/{id}/{brandid}/destroygroupprice', [Admin\BrandController::class, 'destroygroupprice']);

        Route::resource('products', Admin\ProductController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('products/{id}/destroy', [Admin\ProductController::class, 'destroy']);
        Route::post('products/{id}/{status}/updatestatus', [Admin\ProductController::class, 'updatestatus']);
        Route::post('products/bulkupdate', [Admin\ProductController::class, 'bulkupdate']);

        Route::get('products/{id}/quantity', [Admin\ProductController::class, 'quantity']);
        Route::post('products/updatequantity', [Admin\ProductController::class, 'updatequantity']);
        Route::get('products/{id}/gallery', [Admin\ProductController::class, 'gallery']);
        Route::post('products/addgallery', [Admin\ProductController::class, 'addgallery']);
        Route::post('products/{id}/{status}/updategallerystatus', [Admin\ProductController::class, 'updategallerystatus']);
        Route::post('products/{id}/destroygallery', [Admin\ProductController::class, 'destroygallery']);
        Route::get('products/{id}/productoptions', [Admin\ProductController::class, 'productoptions']);
        Route::post('products/addoptions', [Admin\ProductController::class, 'addoptions']);
        Route::get('products/options/{id}/{prodid}/editoptions', [Admin\ProductController::class, 'editproductoptions']);
        Route::post('products/updateoptions', [Admin\ProductController::class, 'updateoptions']);
        Route::post('products/options/{id}/{status}/updateoptionstatus', [Admin\ProductController::class, 'updateoptionstatus']);
        Route::post('products/options/{id}/destroyoption', [Admin\ProductController::class, 'destroyoption']);
        Route::post('products/options/bulkoptionupdate', [Admin\ProductController::class, 'bulkoptionupdate']);

        Route::get('products/{id}/groupprice', [Admin\ProductController::class, 'groupprice']);
        Route::post('products/addgroupprice', [Admin\ProductController::class, 'addgroupprice']);
        Route::get('products/groupprice/{id}/{productid}/editgroupprice', [Admin\ProductController::class, 'editgroupprice']);
        Route::post('products/updategroupprice', [Admin\ProductController::class, 'updategroupprice']);
        Route::post('products/groupprice/{id}/{productid}/destroygroupprice', [Admin\ProductController::class, 'destroygroupprice']);
        Route::get('exportproducts', [Admin\ProductController::class, 'exportproducts']);
        Route::get('clearproductsearch', [Admin\ProductController::class, 'clearproductsearch']);

        Route::resource('subscriber', Admin\SubscriberController::class)->except(['show']);
        Route::post('subscriber/{id}/destroy', [Admin\SubscriberController::class, 'destroy']);
        Route::post('subscriber/{id}/{status}/updatestatus', [Admin\SubscriberController::class, 'updatestatus']);

        Route::resource('local_shipping_methods', Admin\LocalShippingController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('local_shipping_methods/{id}/destroy', [Admin\LocalShippingController::class, 'destroy']);
        Route::post('local_shipping_methods/{id}/{status}/updatestatus', [Admin\LocalShippingController::class, 'updatestatus']);

        Route::resource('international_shipping_methods', Admin\InternationalShippingController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('international_shipping_methods/{id}/destroy', [Admin\InternationalShippingController::class, 'destroy']);
        Route::post('international_shipping_methods/{id}/{status}/updatestatus', [Admin\InternationalShippingController::class, 'updatestatus']);

        Route::resource('static_pages', Admin\PageContentController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('static_pages/{id}/destroy', [Admin\PageContentController::class, 'destroy']);
        Route::post('static_pages/{id}/{status}/updatestatus', [Admin\PageContentController::class, 'updatestatus']);
        Route::post('static_pages/bulkupdate', [Admin\PageContentController::class, 'bulkupdate']);

        Route::resource('promotions', Admin\PromotionsController::class);
        Route::post('promotions/{id}/destroy', [Admin\PromotionsController::class, 'destroy']);
        Route::post('promotions/{id}/{status}/updatestatus', [Admin\PromotionsController::class, 'updatestatus']);
        Route::post('promotions/bulkupdate', [Admin\PromotionsController::class, 'bulkupdate']);

        Route::resource('banner_ads', Admin\BanneradsController::class);
        Route::post('banner_ads/{id}/destroy', [Admin\BanneradsController::class, 'destroy']);
        Route::post('banner_ads/{id}/{status}/updatestatus', [Admin\BanneradsController::class, 'updatestatus']);
        Route::post('banner_ads/bulkupdate', [Admin\BanneradsController::class, 'bulkupdate']);

        Route::resource('customergroup', Admin\CustomerGroupController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('customergroup/{id}/destroy', [Admin\CustomerGroupController::class, 'destroy']);
        Route::post('customergroup/{id}/{status}/updatestatus', [Admin\CustomerGroupController::class, 'updatestatus']);

        Route::resource('emailtemplate', Admin\EmailTemplateController::class);
        Route::post('emailtemplate/{id}/destroy', [Admin\EmailTemplateController::class, 'destroy']);
        Route::post('emailtemplate/{id}/{status}/updatestatus', [Admin\EmailTemplateController::class, 'updatestatus']);

        Route::resource('customer', Admin\CustomerController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('customer/{id}/destroy', [Admin\CustomerController::class, 'destroy']);
        Route::post('customer/{id}/{status}/updatestatus', [Admin\CustomerController::class, 'updatestatus']);

        Route::resource('orders', Admin\OrderController::class)->only(['index', 'show', 'edit', 'destroy']);
        Route::post('orders/{id}/destroy', [Admin\OrderController::class, 'destroy']);
        Route::get('archives', [Admin\OrderController::class, 'deletedorders']);
        Route::post('orders/bulkaction', [Admin\OrderController::class, 'bulkaction']);
        Route::get('orders/{id}/selfcollect', [Admin\OrderController::class, 'selfcollect']);
        Route::post('orders/updateselfcollect', [Admin\OrderController::class, 'updateselfcollect']);
        Route::get('orders/{id}/singledelivery', [Admin\OrderController::class, 'singledelivery']);
        Route::post('orders/updatesingledelivery', [Admin\OrderController::class, 'updatesingledelivery']);
        Route::get('orders/{id}/multipledelivery', [Admin\OrderController::class, 'multipledelivery']);
        Route::post('orders/updatemultipledelivery', [Admin\OrderController::class, 'updatemultipledelivery']);
        Route::get('orders/{id}/{infoid}/deliveryinfo', [Admin\OrderController::class, 'deliveryinfo']);
        Route::post('orders/updatedeliveryinfo', [Admin\OrderController::class, 'updatedeliveryinfo']);
        Route::get('orders/{id}/deliverytrack', [Admin\OrderController::class, 'deliverytrack']);
        Route::get('orders/{id}/trackorder', [Admin\OrderController::class, 'trackorder']);
        Route::get('vieworders/{id}', [Admin\OrderController::class, 'vieworder']);
        Route::get('exportorders', [Admin\OrderController::class, 'exportorders']);
        Route::get('archiveorder/{orderid}', [Admin\OrderController::class, 'archiveorder']);
        Route::get('pendingorders', [Admin\OrderController::class, 'pendingorders']);
        Route::get('pendingorders/{id}', [Admin\OrderController::class, 'pendingshow'])->whereNumber('id');
        Route::post('pendingorders/{id}/destroy', [Admin\OrderController::class, 'pendingdestroy'])->whereNumber('id');
        Route::post('pendingorders/pendingbulkaction', [Admin\OrderController::class, 'pendingbulkaction']);
        Route::get('exportpendingorders', [Admin\OrderController::class, 'exportpendingorders']);
        Route::post('remove-order-items', [Admin\OrderController::class, 'removeOrderItems']);
        Route::post('fetch_otions_and_price', [Admin\OrderController::class, 'fetchOtionsAndPrice']);
        Route::post('add_more_items_to_order', [Admin\OrderController::class, 'addMoreItemsToOrder']);
        Route::post('update_order_item', [Admin\OrderController::class, 'updateOrderItem']);
        Route::get('search/prods', [Admin\OrderController::class, 'searchProd']);

        Route::get('/scheduled-tasks', [Admin\ScheduledTaskController::class, 'index']);
        Route::post('/scheduled-tasks/run', [Admin\ScheduledTaskController::class, 'run']);

        Route::resource('manageadmin', Admin\ManageAdminController::class);
        Route::post('manageadmin/{id}/destroy', [Admin\ManageAdminController::class, 'destroy']);

        Route::resource('/passwordchange', Admin\PasswordChangeController::class)->only(['index', 'store']);

        Route::resource('subadmin_settings', Admin\SettingsController::class)->only(['index', 'update']);
        Route::post('subadmin_settings', [Admin\SettingsController::class, 'update']);

        Route::resource('payment_settings', Admin\PaymentSettingsController::class)->only(['index', 'update']);

        Route::resource('shipping_methods', Admin\ShippingMethodController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::post('shipping_methods/{id}/destroy', [Admin\ShippingMethodController::class, 'destroy']);
        Route::post('shipping_methods/{id}/{status}/updatestatus', [Admin\ShippingMethodController::class, 'updatestatus']);

        Route::resource('paymentmethods', Admin\PaymentMethodsController::class)->only(['index', 'edit', 'update']);
        Route::post('paymentmethods/{id}/{status}/updatestatus', [Admin\PaymentMethodsController::class, 'updatestatus']);


        Route::resource('/page_content', Admin\Page_ContentController::class)->only(['index']);

        Route::resource('banner_master', Admin\MastheadImageController::class);
        Route::post('banner_master/{id}/destroy', [Admin\MastheadImageController::class, 'destroy']);
        Route::post('banner_master/{id}/{status}/updatestatus', [Admin\MastheadImageController::class, 'updatestatus']);
        Route::post('banner_master/bulkupdate', [Admin\MastheadImageController::class, 'bulkupdate']);

        Route::resource('/home_banner', Admin\Home_BannerController::class)->only(['index']);
        Route::resource('/advertising_banner', Admin\Advertising_BannerController::class)->only(['index']);

        // Old address of the brand list (side menu): same screen as /admin/brands
        Route::redirect('/brand', '/admin/brands');

        // Old address of the product list (side menu): same screen as /admin/products
        Route::redirect('/product', '/admin/products');

        Route::resource('/producttag', Admin\ProductTagController::class);
        Route::post('/producttag/{id}/destroy', [Admin\ProductTagController::class, 'destroy']);
        Route::post('/producttag/{id}/{status}/updatestatus', [Admin\ProductTagController::class, 'updatestatus']);

        Route::resource('/menu', Admin\MenuController::class);
        Route::post('/menu/{id}/destroy', [Admin\MenuController::class, 'destroy']);
        Route::post('/menu/bulkupdate', [Admin\MenuController::class, 'bulkupdate']);

        Route::resource('announcement', Admin\AnnouncementController::class);
        Route::post('announcement/{id}/destroy', [Admin\AnnouncementController::class, 'destroy']);
        Route::post('announcement/{id}/{status}/updatestatus', [Admin\AnnouncementController::class, 'updatestatus']);

        Route::get('/couponcode/customers', [Admin\CouponcodeController::class, 'customers']);
        Route::resource('/couponcode', Admin\CouponcodeController::class)->except(['show']);
        Route::post('/couponcode/{id}/destroy', [Admin\CouponcodeController::class, 'destroy']);
        Route::post('/couponcode/{id}/{status}/updatestatus', [Admin\CouponcodeController::class, 'updatestatus']);

        Route::resource('socialmedia', Admin\SocialmediaController::class)->only(['index', 'store']);

        Route::resource('smstemplate', Admin\SMSTemplateController::class);
        Route::post('smstemplate/{id}/destroy', [Admin\SMSTemplateController::class, 'destroy']);
        Route::post('smstemplate/{id}/{status}/updatestatus', [Admin\SMSTemplateController::class, 'updatestatus']);

        Route::resource('roleandrights', Admin\RoleRightsController::class);
        Route::post('roleandrights/{id}/destroy', [Admin\RoleRightsController::class, 'destroy']);
    });
});
