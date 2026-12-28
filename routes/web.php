<?php

use App\Http\Controllers\CartMobileController;
use App\Http\Controllers\CommonMobileController;
use App\Http\Controllers\CustomerMobileController;
use App\Http\Controllers\ProductMobileController;
use App\Http\Controllers as HWCController;
use App\Http\Middleware\CheckStatus;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Loaded with the "web" middleware group (see bootstrap/app.php).
|
 */

Route::middleware([CheckStatus::class])->group(function(){
    
    Route::post('/punchout/setup', [HWCController\PunchoutController::class, 'setup']);
    Route::get('/punchout/login', [HWCController\PunchoutController::class, 'login']);
    Route::get('/punchout/checkout', [HWCController\PunchoutController::class, 'checkout']);
    Route::get('/punchout/final_cxml', [HWCController\PunchoutController::class, 'checkoutTest']);

    Route::get('/', [HWCController\HomeController::class, 'index']);
    
    Route::match(['get', 'post'], '/newslettersubscribe', [HWCController\HomeController::class, 'newslettersubscribe']);
    Route::get('/unsubscribe/{email}', [HWCController\HomeController::class, 'unsubscribe'])->name('unsubscribe');
    
    Route::match(['get', 'post'], 'contactus', [HWCController\HomeController::class, 'contactus']);
    Route::match(['get', 'post'], 'submitfeedback', [HWCController\HomeController::class, 'submitfeedback']);
    
    Route::resource('/customer', HWCController\CustomerController::class)->only(['index', 'store', 'show']);
    Route::post('/chkcustomerexist', [HWCController\CustomerController::class, 'chkcustomerexist']);
    
    // Bootstrap auth screens (laravel/ui). Old screens: CustomerController@login / @register
    Route::get('login', [HWCController\Auth\LoginController::class, 'showLoginForm'])->name('login');
    Route::post('logincheck', [HWCController\Auth\LoginController::class, 'logincheck'])->name('logincheck');
    Route::get('logout', [HWCController\Auth\LoginController::class, 'logout'])->name('logout');

    Route::get('register', [HWCController\Auth\RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('register', [HWCController\Auth\RegisterController::class, 'register']);

    Route::get('/forgotpassword', [HWCController\CustomerController::class, 'forgotpassword'])->name('forgotpassword');
    Route::match(['get', 'post'], '/sendforgotemail', [HWCController\CustomerController::class, 'sendforgotemail']);
    Route::get('/resetpassword/{token}', [HWCController\CustomerController::class, 'resetpassword'])->name('resetpassword');
    Route::post('/updateresetpassword', [HWCController\CustomerController::class, 'updateresetpassword']);
    
    Route::post('/customer/updatepersonalinfo', [HWCController\CustomerController::class, 'updatepersonalinfo']);
    Route::post('/customer/updateprofile', [HWCController\CustomerController::class, 'updateprofile']);
    Route::post('/customer/updatepassword', [HWCController\CustomerController::class, 'updatepassword']);
    
    Route::post('addtofavorite', [HWCController\UserController::class, 'addtofavorite']);
    Route::post('removefromfavorite', [HWCController\UserController::class, 'removefromfavorite']);
    
    
    Route::get('category/{category}', [HWCController\ProductController::class, 'productsByCategory']);
    Route::get('categories/{category}', [HWCController\ProductController::class, 'listSubCategories']);
    Route::get('types', [HWCController\ProductController::class, 'alltypes']);
    
    Route::get('prod/{product}', [HWCController\ProductController::class, 'productDetails']);
    
    Route::get('promotions', [HWCController\ProductController::class, 'promotions'])->name('promotions');
    Route::get('new-arrival', [HWCController\ProductController::class, 'newArrivals'])->name('newarrivals');
    
    Route::match(['get', 'post'], '/brands', [HWCController\ProductController::class, 'brands']);
    Route::match(['get', 'post'], 'brand/{brand}', [HWCController\ProductController::class, 'branditems']);
    Route::post('/setOptionPrice', [HWCController\ProductController::class, 'setOptionPrice']);
    Route::get('search', [HWCController\ProductController::class, 'search'])->name('search');
    Route::post('/productrating', [HWCController\ProductController::class, 'productrating']);
    Route::post('/enquiryemailus', [HWCController\ProductController::class, 'enquiryemailus']);
    Route::post('/getproductslist', [HWCController\ProductController::class, 'getproductslist']);
    Route::post('/gettypeslist', [HWCController\ProductController::class, 'gettypeslist']);
    Route::post('submitqa', [HWCController\ProductController::class, 'submitqa']);
    
    Route::resource('cart', HWCController\CartController::class)->only(['index']);
    Route::post('addtocart', [HWCController\CartController::class, 'addtocart']);
    Route::get('/clearcart', [HWCController\CartController::class, 'clearcart']);
    Route::get('removecartitem/{key}/{productid}', [HWCController\CartController::class, 'removeCartItem']);
    Route::get('checkout', [HWCController\CartController::class, 'checkout']);
    Route::match(['get', 'post'], '/getdeliverymethods', [HWCController\CartController::class, 'getdeliverymethods']);
    Route::match(['get', 'post'], 'updatecartqty', [HWCController\CartController::class, 'updateCartQty']);
    Route::post('applycouponcode', [HWCController\CartController::class, 'applycouponcode'])->middleware('throttle:20,1');
    Route::get('cancelcoupon', [HWCController\CartController::class, 'cancelcoupon']);

    Route::middleware('auth')->group(function(){

        // Checkout form posts here, then redirects to the GET page (no "resubmit form" on refresh/back).
        Route::post('placeorder', [HWCController\CartController::class, 'storeCheckout']);
        Route::get('placeorder', [HWCController\CartController::class, 'placeorder']);

        // Payment choice posts here and is always redirected; a GET (refresh, bookmark) goes back to the payment page.
        Route::post('paymentform', [HWCController\CartController::class, 'paymentform']);
        Route::get('paymentform', fn () => redirect('placeorder'));

        // Creates a quotation, so POST + CSRF only; a GET (refresh, prefetch, old link) goes back to the payment page.
        Route::post('quotation', [HWCController\CartController::class, 'quotation']);
        Route::get('quotation', fn () => redirect('placeorder'));

        // Card payments: Stripe Payment Element on GET /stripe; Stripe.js returns to /stripe/return.
        // Card details go browser -> Stripe only. The old raw-card endpoint just redirects now.
        Route::get('stripe', [HWCController\PaymentController::class, 'stripe']);
        Route::get('stripe/return', [HWCController\PaymentController::class, 'stripeReturn']);
        Route::match(['get', 'post'], 'stripePaymentProcess', fn () => redirect('stripe'));
        Route::match(['get', 'post'], '/success', [HWCController\PaymentController::class, 'success']);
        // PayPal / Atome (from paymentform): start at the gateway, which sends the customer back to .../return.
        Route::get('paypal', [HWCController\PaymentController::class, 'paypal']);
        Route::get('paypal/return', [HWCController\PaymentController::class, 'paypalReturn']);
        Route::get('atome', [HWCController\PaymentController::class, 'atome']);
        Route::get('atome/return', [HWCController\PaymentController::class, 'atomeReturn']);
        // GrabPay (from paymentform): charge/init then GrabID; Grab returns the customer to /success?orderid=ID.
        // (The old /grabpay-complete test endpoint printed the GrabPay client secret; removed.)
        Route::get('/grabpay', [HWCController\PaymentController::class, 'grabpay']);
        // Old failure page (removed: it marked any ?orderid= as failed / quotations as converted).
        // Failures now stay on the payment page; old links just go back there.
        Route::get('/cancelpayment', fn () => redirect('placeorder'));
        Route::match(['get', 'post'], '/grabpaywebhook', [HWCController\PaymentController::class, 'grabpaywebhook']);

        Route::get('/removefavproduct/{id}', [HWCController\CustomerController::class, 'removefavproduct']);
        Route::match(['get', 'post'], '/trackorder/{orderid}/{trackingno}', [HWCController\CustomerController::class, 'trackorder']);
        Route::get('/orderdeliveryinfo/{orderid}', [HWCController\CustomerController::class, 'orderdeliveryinfo']);

        Route::get('invoice/{orderid}', [HWCController\CartController::class, 'invoice']);

        Route::prefix('update')->group(function(){
            Route::post('personalinfo', [HWCController\UserController::class, 'updatepersonalinfo']);
            Route::post('address', [HWCController\UserController::class, 'updateAddress']);
            Route::post('password', [HWCController\UserController::class, 'updatePassword']);
        });
        
        Route::get('orders', [HWCController\UserController::class, 'myOrders']);
        Route::get('orders/info/{orderid}', [HWCController\UserController::class, 'orderdetails']);
        // Invoice / quotation PDF (replaces /pdf/pdf/generatepdf.php).
        Route::get('orders/{orderid}/pdf', [HWCController\UserController::class, 'downloadpdf'])->whereNumber('orderid');
        Route::get('orders/pending', [HWCController\UserController::class, 'pendingOrders']);

        Route::get('quotations', [HWCController\UserController::class, 'quotations']);
        // Own quotations, or a group member's for a group admin (checked in the controller).
        Route::get('quotations/{orderid}', [HWCController\UserController::class, 'quotationdetails']);
        // Approving changes data: POST + CSRF only; an old GET link just opens the quotation.
        Route::post('approvequotation/{orderid}', [HWCController\CustomerController::class, 'approvequotation']);
        Route::get('approvequotation/{orderid}', fn ($orderid) => redirect('quotations/' . (int) $orderid));
        Route::get('downloadquotation/{orderid}', [HWCController\UserController::class, 'downloadquotation']); // old link -> orders/{id}/pdf

        Route::get('makepayment/{orderid}', [HWCController\CartController::class, 'makepayment']);

        // Paying a quotation at its quoted prices: choose card / PayPal / Atome, then the gateway returns here.
        Route::get('quotations/{orderid}/pay', [HWCController\QuotationPaymentController::class, 'show'])->whereNumber('orderid');
        Route::post('quotations/{orderid}/pay', [HWCController\QuotationPaymentController::class, 'choose'])->whereNumber('orderid');
        Route::get('quotations/{orderid}/pay/paypal/return', [HWCController\QuotationPaymentController::class, 'paypalReturn'])->whereNumber('orderid');
        Route::get('quotations/{orderid}/pay/atome/return', [HWCController\QuotationPaymentController::class, 'atomeReturn'])->whereNumber('orderid');

        Route::get('personalinfo', [HWCController\UserController::class, 'personalInfo']);
        Route::get('favourite-products', [HWCController\UserController::class, 'favouriteProducts']);
        Route::permanentRedirect('favouriteproducts', 'favourite-products'); // old URL (bookmarks, old menu links)
        Route::get('address', [HWCController\UserController::class, 'address']);
        Route::get('changepassword', [HWCController\UserController::class, 'changePassword']);
        // No update / destroy: they changed or deleted any customer by id. Customers edit their own details in UserController
        Route::resource('customer', HWCController\CustomerController::class)->only(['index', 'store', 'show']);
    });

});
// Mobile App - Start
Route::get('/mobileversions', [CommonMobileController::class, 'mobileversions']);

    Route::post('/storecustomer', [CustomerMobileController::class, 'storecustomer'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/chkcustomeravailable', [CustomerMobileController::class, 'chkcustomeravailable'])->middleware('mobile.guard');
    Route::post('/customerlogin', [CustomerMobileController::class, 'customerlogin'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/customerdata', [CustomerMobileController::class, 'customerdata'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/changecustomerpassword', [CustomerMobileController::class, 'changecustomerpassword'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/customerforgotpassword', [CustomerMobileController::class, 'customerforgotpassword'])->middleware('mobile.guard');

    Route::match(['get', 'post'], '/mywishlist', [CustomerMobileController::class, 'mywishlist'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/addwishlist', [CustomerMobileController::class, 'addwishlist'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/removefromwishlist', [CustomerMobileController::class, 'removefromwishlist'])->middleware('mobile.guard');

    Route::match(['get', 'post'], '/orderlist', [CustomerMobileController::class, 'orderlist'])->middleware('mobile.guard');
    Route::match(['get', 'post'], '/orderinfo', [CustomerMobileController::class, 'orderinfo'])->middleware('mobile.guard');

    Route::post('/updatecustomerdata', [CustomerMobileController::class, 'updatecustomerdata'])->middleware('mobile.guard');
    Route::get('/allcategory', [CommonMobileController::class, 'allcategory']);
    Route::get('/allbrands', [CommonMobileController::class, 'allbrands']);
    Route::get('/allcountries', [CommonMobileController::class, 'allcountries']);

    Route::get('/allbrandswithorder', [CommonMobileController::class, 'allbrandswithorder']);

    Route::get('/offermessages', [CommonMobileController::class, 'offermessages']);

    Route::get('/popularbrands', [CommonMobileController::class, 'popularbrands']);
    Route::get('/brandbyfilter/{filter}', [CommonMobileController::class, 'brandbyfilter']);
    Route::get('/offerCategories', [CommonMobileController::class, 'offerCategories']);
    Route::get('/homebanners', [CommonMobileController::class, 'homebanners']);
    Route::get('/adbanners', [CommonMobileController::class, 'adbanners']);
    Route::get('/terms', [CommonMobileController::class, 'terms']);
    Route::post('/sendfeedback', [CommonMobileController::class, 'sendfeedback']);

    Route::get('/promotionalitems', [ProductMobileController::class, 'promotionalitems']);
    Route::match(['get', 'post'], '/branditems', [ProductMobileController::class, 'branditems']);
    Route::match(['get', 'post'], '/categoryitems', [ProductMobileController::class, 'categoryitems']);
    Route::match(['get', 'post'], '/childcategories', [CommonMobileController::class, 'childcategories']);
    Route::match(['get', 'post'], '/itemdetails', [ProductMobileController::class, 'itemdetails']);
    Route::match(['get', 'post'], '/childcategorywithproducts', [ProductMobileController::class, 'childcategorywithproducts']);
    Route::get('/allitems', [ProductMobileController::class, 'allitems']);
    Route::get('/promotionalitemnames', [ProductMobileController::class, 'promotionalitemnames']);
    Route::get('/allitemnames', [ProductMobileController::class, 'allitemnames']);
    Route::any('/sendqa', [ProductMobileController::class, 'sendqa']);

    Route::match(['get', 'post'], '/storeproductrating', [ProductMobileController::class, 'storeproductrating']);

    Route::get('/shoppingcart', [CartMobileController::class, 'shoppingcart']);
    Route::match(['get', 'post'], '/addtoshoppingcart', [CartMobileController::class, 'addtoshoppingcart']);
    Route::get('/clearshoppingcart', [CartMobileController::class, 'clearshoppingcart']);
    Route::get('/removeshoppingcartitem', [CartMobileController::class, 'removeshoppingcartitem']);
    Route::match(['get', 'post'], '/updateshoppingcart', [CartMobileController::class, 'updateshoppingcart']);
    Route::get('/shippingmethods', [CartMobileController::class, 'shippingmethods']);
    Route::get('/paymethods', [CartMobileController::class, 'paymethods']);
    Route::post('/createorder', [CartMobileController::class, 'createorder'])->middleware('mobile.guard:log');
    Route::match(['get', 'post'], '/updateorder', [CartMobileController::class, 'updateorder'])->middleware('mobile.guard:log');
    Route::post('/getshipandpackingprice', [CartMobileController::class, 'getshipandpackingprice']);

    Route::match(['get', 'post'], '/paypalsuccess', [CartMobileController::class, 'paypalsuccess'])->middleware('mobile.guard:log');
    Route::match(['get', 'post'], '/discountcoupon', [CartMobileController::class, 'discountcoupon']);

    Route::match(['get', 'post'], '/successorder', [CartMobileController::class, 'successorder'])->middleware('mobile.guard:log');
    Route::match(['get', 'post'], '/cancelorder', [CartMobileController::class, 'cancelorder'])->middleware('mobile.guard');

// Route::get('prod_price_update', [HomeController::class, 'prodPriceUpdate']);
// Route::get('prod_option_price_update', [HomeController::class, 'prodOptionPriceUpdate']);

//Mobile App - End

// Admin routes (must be registered before the /{urlkey} catch-all)
require __DIR__ . '/admin.php';

// For search engines; no session or cookies needed
Route::get('/sitemap.xml', HWCController\SitemapController::class)->withoutMiddleware('web');

Route::get('/{urlkey}', [HWCController\HomeController::class, 'staticpages']);
