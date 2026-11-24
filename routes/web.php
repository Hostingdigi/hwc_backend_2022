<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CartMobileController;
use App\Http\Controllers\CommonMobileController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerMobileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductMobileController;
use App\Http\Controllers\PunchoutController;
use App\Http\Controllers\QuotationPaymentController;
use App\Http\Controllers\UserController;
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
    
    Route::post('/punchout/setup', [PunchoutController::class, 'setup']);
    Route::get('/punchout/login', [PunchoutController::class, 'login']);
    Route::get('/punchout/checkout', [PunchoutController::class, 'checkout']);
    Route::get('/punchout/final_cxml', [PunchoutController::class, 'checkoutTest']);

    Route::get('/', [HomeController::class, 'index']);
    
    Route::match(['get', 'post'], '/newslettersubscribe', [HomeController::class, 'newslettersubscribe']);
    Route::get('/unsubscribe/{email}', [HomeController::class, 'unsubscribe'])->name('unsubscribe');
    
    Route::match(['get', 'post'], 'contactus', [HomeController::class, 'contactus']);
    Route::match(['get', 'post'], 'submitfeedback', [HomeController::class, 'submitfeedback']);
    
    Route::resource('/customer', CustomerController::class)->except(['create', 'edit']);
    Route::post('/chkcustomerexist', [CustomerController::class, 'chkcustomerexist']);
    
    // Bootstrap auth screens (laravel/ui). Old screens: CustomerController@login / @register
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('logincheck', [LoginController::class, 'logincheck'])->name('logincheck');
    Route::get('logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('register', [RegisterController::class, 'register']);

    Route::get('/forgotpassword', [CustomerController::class, 'forgotpassword'])->name('forgotpassword');
    Route::match(['get', 'post'], '/sendforgotemail', [CustomerController::class, 'sendforgotemail']);
    Route::get('/resetpassword/{token}', [CustomerController::class, 'resetpassword'])->name('resetpassword');
    Route::post('/updateresetpassword', [CustomerController::class, 'updateresetpassword']);
    
    Route::post('/customer/updatepersonalinfo', [CustomerController::class, 'updatepersonalinfo']);
    Route::post('/customer/updateprofile', [CustomerController::class, 'updateprofile']);
    Route::post('/customer/updatepassword', [CustomerController::class, 'updatepassword']);
    
    Route::match(['get', 'post'], '/addtofavorite', [CustomerController::class, 'addtofavorite']);
    
    Route::get('/encryptpassword', [CustomerController::class, 'encryptpassword']);
    
    Route::get('category/{category}', [ProductController::class, 'productsByCategory']);
    Route::get('/type/{category}', [ProductController::class, 'types']);
    Route::get('/types', [ProductController::class, 'alltypes']);
    
    Route::get('prod/{product}', [ProductController::class, 'productDetails']);
    
    Route::get('promotions', [ProductController::class, 'promotions'])->name('promotions');
    Route::get('new-arrival', [ProductController::class, 'newArrivals'])->name('newarrivals');
    
    Route::match(['get', 'post'], '/brands', [ProductController::class, 'brands']);
    Route::match(['get', 'post'], 'brand/{brand}', [ProductController::class, 'branditems']);
    Route::post('/setOptionPrice', [ProductController::class, 'setOptionPrice']);
    Route::match(['get', 'post'], 'search', [ProductController::class, 'search'])->name('search');
    Route::post('/productrating', [ProductController::class, 'productrating']);
    Route::post('/enquiryemailus', [ProductController::class, 'enquiryemailus']);
    Route::post('/getproductslist', [ProductController::class, 'getproductslist']);
    Route::post('/gettypeslist', [ProductController::class, 'gettypeslist']);
    Route::post('submitqa', [ProductController::class, 'submitqa']);
    
    Route::resource('cart', CartController::class)->only(['index']);
    Route::match(['get', 'post'], 'addtocart', [CartController::class, 'addtocart']);
    Route::get('/clearcart', [CartController::class, 'clearcart']);
    Route::get('/addtocartstatus', [CartController::class, 'addtocartstatus']);
    Route::get('removecartitem/{key}/{productid}', [CartController::class, 'removeCartItem']);
    Route::post('/updatecart', [CartController::class, 'updatecart']);
    Route::get('checkout', [CartController::class, 'checkout']);
    Route::match(['get', 'post'], '/getdeliverymethods', [CartController::class, 'getdeliverymethods']);
    Route::match(['get', 'post'], 'updatecartqty', [CartController::class, 'updateCartQty']);
    Route::post('/applycouponcode', [CartController::class, 'applycouponcode'])->middleware('throttle:20,1');
    Route::get('/cancelcoupon', [CartController::class, 'cancelcoupon']);

    Route::middleware('auth')->group(function(){

        // Checkout form posts here, then redirects to the GET page (no "resubmit form" on refresh/back).
        Route::post('placeorder', [CartController::class, 'storeCheckout']);
        Route::get('placeorder', [CartController::class, 'placeorder']);

        // Payment choice posts here and is always redirected; a GET (refresh, bookmark) goes back to the payment page.
        Route::post('paymentform', [CartController::class, 'paymentform']);
        Route::get('paymentform', fn () => redirect('placeorder'));

        // Creates a quotation, so POST + CSRF only; a GET (refresh, prefetch, old link) goes back to the payment page.
        Route::post('quotation', [CartController::class, 'quotation']);
        Route::get('quotation', fn () => redirect('placeorder'));

        // Card payments: Stripe Payment Element on GET /stripe; Stripe.js returns to /stripe/return.
        // Card details go browser -> Stripe only. The old raw-card endpoint just redirects now.
        Route::get('stripe', [PaymentController::class, 'stripe']);
        Route::get('stripe/return', [PaymentController::class, 'stripeReturn']);
        Route::match(['get', 'post'], 'stripePaymentProcess', fn () => redirect('stripe'));
        Route::match(['get', 'post'], '/success', [PaymentController::class, 'success']);
        // PayPal / Atome (from paymentform): start at the gateway, which sends the customer back to .../return.
        Route::get('paypal', [PaymentController::class, 'paypal']);
        Route::get('paypal/return', [PaymentController::class, 'paypalReturn']);
        Route::get('atome', [PaymentController::class, 'atome']);
        Route::get('atome/return', [PaymentController::class, 'atomeReturn']);
        // GrabPay (from paymentform): charge/init then GrabID; Grab returns the customer to /success?orderid=ID.
        // (The old /grabpay-complete test endpoint printed the GrabPay client secret; removed.)
        Route::get('/grabpay', [PaymentController::class, 'grabpay']);
        // Old failure page (removed: it marked any ?orderid= as failed / quotations as converted).
        // Failures now stay on the payment page; old links just go back there.
        Route::get('/cancelpayment', fn () => redirect('placeorder'));
        Route::match(['get', 'post'], '/grabpaywebhook', [PaymentController::class, 'grabpaywebhook']);

        Route::get('/removefavproduct/{id}', [CustomerController::class, 'removefavproduct']);
        Route::match(['get', 'post'], '/trackorder/{orderid}/{trackingno}', [CustomerController::class, 'trackorder']);
        Route::get('/orderdeliveryinfo/{orderid}', [CustomerController::class, 'orderdeliveryinfo']);

        Route::get('invoice/{orderid}', [CartController::class, 'invoice']);

        Route::prefix('update')->group(function(){
            Route::post('personalinfo', [UserController::class, 'updatepersonalinfo']);
            Route::post('address', [UserController::class, 'updateAddress']);
            Route::post('password', [UserController::class, 'updatePassword']);
        });
        Route::get('orders', [UserController::class, 'myOrders']);
        Route::get('orders/info/{orderid}', [UserController::class, 'orderdetails']);
        // Invoice / quotation PDF (replaces /pdf/pdf/generatepdf.php).
        Route::get('orders/{orderid}/pdf', [UserController::class, 'downloadpdf'])->whereNumber('orderid');
        Route::get('orders/pending', [UserController::class, 'pendingOrders']);

        Route::get('quotations', [UserController::class, 'quotations']);
        // Own quotations, or a group member's for a group admin (checked in the controller).
        Route::get('quotations/{orderid}', [UserController::class, 'quotationdetails']);
        // Approving changes data: POST + CSRF only; an old GET link just opens the quotation.
        Route::post('approvequotation/{orderid}', [CustomerController::class, 'approvequotation']);
        Route::get('approvequotation/{orderid}', fn ($orderid) => redirect('quotations/' . (int) $orderid));
        Route::get('downloadquotation/{orderid}', [UserController::class, 'downloadquotation']); // old link -> orders/{id}/pdf

        Route::get('makepayment/{orderid}', [CartController::class, 'makepayment']);

        // Paying a quotation at its quoted prices: choose card / PayPal / Atome, then the gateway returns here.
        Route::get('quotations/{orderid}/pay', [QuotationPaymentController::class, 'show'])->whereNumber('orderid');
        Route::post('quotations/{orderid}/pay', [QuotationPaymentController::class, 'choose'])->whereNumber('orderid');
        Route::get('quotations/{orderid}/pay/paypal/return', [QuotationPaymentController::class, 'paypalReturn'])->whereNumber('orderid');
        Route::get('quotations/{orderid}/pay/atome/return', [QuotationPaymentController::class, 'atomeReturn'])->whereNumber('orderid');

        Route::get('personalinfo', [UserController::class, 'personalInfo']);
        Route::get('favouriteproducts', [CustomerController::class, 'favouriteproducts']);
        Route::get('address', [UserController::class, 'address']);
        Route::get('changepassword', [UserController::class, 'changePassword']);
        Route::resource('customer', CustomerController::class);
    });

});
// Mobile App - Start
// Original mobile app, replaced by /api/v2 (see App\Http\Middleware\LegacyMobileApi)
// Still answers when LEGACY_MOBILE_API=off, so the old app can prompt for the update
Route::get('/mobileversions', [CommonMobileController::class, 'mobileversions'])->middleware('legacy.mobile:always');

Route::middleware('legacy.mobile')->group(function () {
    Route::post('/storecustomer', [CustomerMobileController::class, 'storecustomer']);
    Route::match(['get', 'post'], '/chkcustomeravailable', [CustomerMobileController::class, 'chkcustomeravailable']);
    Route::post('/customerlogin', [CustomerMobileController::class, 'customerlogin']);
    Route::match(['get', 'post'], '/customerdata', [CustomerMobileController::class, 'customerdata']);
    Route::match(['get', 'post'], '/changecustomerpassword', [CustomerMobileController::class, 'changecustomerpassword']);
    Route::match(['get', 'post'], '/customerforgotpassword', [CustomerMobileController::class, 'customerforgotpassword']);

    Route::match(['get', 'post'], '/mywishlist', [CustomerMobileController::class, 'mywishlist']);
    Route::match(['get', 'post'], '/addwishlist', [CustomerMobileController::class, 'addwishlist']);
    Route::match(['get', 'post'], '/removefromwishlist', [CustomerMobileController::class, 'removefromwishlist']);

    Route::match(['get', 'post'], '/orderlist', [CustomerMobileController::class, 'orderlist']);
    Route::match(['get', 'post'], '/orderinfo', [CustomerMobileController::class, 'orderinfo']);

    Route::post('/updatecustomerdata', [CustomerMobileController::class, 'updatecustomerdata']);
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
    Route::post('/createorder', [CartMobileController::class, 'createorder']);
    Route::match(['get', 'post'], '/updateorder', [CartMobileController::class, 'updateorder']);
    Route::post('/getshipandpackingprice', [CartMobileController::class, 'getshipandpackingprice']);

    Route::match(['get', 'post'], '/paypalsuccess', [CartMobileController::class, 'paypalsuccess']);
    Route::match(['get', 'post'], '/discountcoupon', [CartMobileController::class, 'discountcoupon']);

    Route::match(['get', 'post'], '/successorder', [CartMobileController::class, 'successorder']);
    Route::match(['get', 'post'], '/cancelorder', [CartMobileController::class, 'cancelorder']);
});

// Route::get('prod_price_update', [HomeController::class, 'prodPriceUpdate']);
// Route::get('prod_option_price_update', [HomeController::class, 'prodOptionPriceUpdate']);

//Mobile App - End

// Admin routes (must be registered before the /{urlkey} catch-all)
require __DIR__ . '/admin.php';

Route::get('/{urlkey}', [HomeController::class, 'staticpages']);
