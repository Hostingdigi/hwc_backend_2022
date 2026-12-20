<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models as HWCModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Services\Quotations;

class UserController extends Controller
{
    protected $paginationLength = 20;
    /**
     * GET /orders?page=N (auth): the customer's orders, newest first, 20 per page (includes/pagination.blade.php).
     * Lines, their product images and the delivery count are loaded up front
     * (the view used to run 2 queries per order plus 1 per product image).
     */
    public function myOrders(Request $request)
    {
        $orders = HWCModel\OrderMaster::where([['user_id', '=', $request->user()->cust_id], ['order_status', '>', '0']])
            ->with(['details:detail_id,order_id,prod_id', 'details.product:Id,Image'])
            ->withCount('deliveries')
            ->orderByDesc('order_id')
            ->paginate($this->paginationLength)
            ->withQueryString();

        if ($redirect = $this->redirectPastLastPage($orders)) return $redirect;

        return view('frontend.customer.myorders', compact('orders'));
    }

    /**
     * A ?page= past the end (an old link, or the last items on the last page were removed):
     * go to the last page that exists instead of showing an empty list.
     */
    private function redirectPastLastPage(\Illuminate\Pagination\LengthAwarePaginator $paginator)
    {
        if ($paginator->isEmpty() && $paginator->currentPage() > 1 && $paginator->lastPage() >= 1) {
            return redirect($paginator->url($paginator->lastPage()));
        }

        return null;
    }

    public function pendingOrders(Request $request)
    {
        $user = $request->user();
        $orders = HWCModel\OrderMaster::where(['user_id' => $user->cust_id, 'order_type' => 1, 'is_fulfilled' => 1, 'order_status' => 0])
            ->orderByDesc('order_id')->paginate($this->paginationLength)->withQueryString(); // page links: includes/pagination.blade.php

        if ($redirect = $this->redirectPastLastPage($orders)) return $redirect;

        return view('frontend.customer.pendingorders', compact('orders'));
    }

    public function quotations(Request $request)
    {
        $user = $request->user();
        $groupadmin = $user->group_admin;

        // Own quotations (+ the group's for a group admin; same rule as the details page).
        // Lines, their product images and the creator are loaded up front (was 2+ queries per quotation in the view).
        $orders = $user->limitToVisibleQuotations(HWCModel\OrderMaster::query())->where('order_type', 2)
            ->with(['details:detail_id,order_id,prod_id', 'details.product:Id,Image', 'customer:cust_id,cust_firstname,cust_lastname'])
            ->latest()->paginate($this->paginationLength)->withQueryString(); // page links: includes/pagination.blade.php

        if ($redirect = $this->redirectPastLastPage($orders)) return $redirect;

        // A coupon that was de-activated or expired no longer discounts an unpaid quotation
        $orders->getCollection()->each(fn ($order) => Quotations::dropInvalidCoupon($order));

        // Same expiry rule as CustomerController::quotationdetails().
        $expiryDays = (int) HWCModel\PaymentSettings::value('quotation_expiry_day');

        return view('frontend.customer.quotations', compact('orders', 'groupadmin', 'expiryDays'));
    }

    public function quotationdetails(Request $request, $orderid)
    {
        $user = $request->user();
        $id = 'quotations';

        // Only the customer's own quotation, or (for a group admin) one from their group.
        $orders = HWCModel\OrderMaster::where('order_id', (int) $orderid)->where('order_type', 2)->first();
        if (! Quotations::canView($user, $orders)) return $this->quotationNotFound();

        // A coupon that was de-activated or expired no longer discounts it (same as at payment)
        Quotations::dropInvalidCoupon($orders);

        $isGroupAdmin = (int) $orders->user_id !== (int) $user->cust_id; // canView: then a group admin

        // The group admin approves a member's quotation (and may also pay it);
        // a member of a group with an admin can pay only once the admin has approved.
        $showapprove = (int) $isGroupAdmin;
        $showproceed = (int) ! Quotations::awaitingApproval($user, $orders);

        $expiredate = Quotations::expiresAt($orders)->format('Y-m-d H:i:s');
        $showbtn = (int) ! Quotations::isExpired($orders);

        $shipCountryData = HWCModel\Country::where('countrycode', $orders->ship_country)->first();
        $billCountryData = HWCModel\Country::where('countrycode', $orders->bill_country)->first();

        $orderdetails = HWCModel\OrderDetails::where('order_id', $orders->order_id)->get();
        return view('frontend.customer.quotationdetails', compact('orders', 'id', 'orderdetails', 'showapprove', 'showproceed', 'showbtn', 'expiredate', 'shipCountryData', 'billCountryData'));
    }

    /**
     * POST /approvequotation/{orderid}: a group admin approves a quotation of a member of their group.
     * Not for the admin's own quotations, and not once converted or expired.
     */
    public function approvequotation(Request $request, $orderid)
    {
        $user = $request->user();
        $order = HWCModel\OrderMaster::where('order_id', (int) $orderid)->where('order_type', 2)->first();

        if (! $order || ! $user->isGroupAdminOf($order)) return $this->quotationNotFound();

        $detailsUrl = 'quotations/' . $order->order_id;

        if ($order->group_admin_approval == 1) {
            return redirect($detailsUrl)->with('success', 'Quotation is already approved.');
        }
        if ($order->quotation_status == 1 || Quotations::isExpired($order)) {
            return redirect($detailsUrl)->with('error', 'This quotation can no longer be approved.');
        }

        HWCModel\OrderMaster::where('order_id', $order->order_id)->update(['group_admin_approval' => 1, 'approved_dt' => now()]);

        return redirect($detailsUrl)->with('success', 'Quotation Successfully Approved!');
    }

    /** The site's "page not found" page with a 404 status (missing quotation, or not this customer's). */
    private function quotationNotFound()
    {
        $staticpage = HWCModel\PageContent::where('UniqueKey', 'page-not-found')->first();
        $bannerads = HWCModel\Bannerads::where(['ban_status' => 1, 'PageId' => 'page-not-found'])->orderBy('display_order')->get();

        return response()->view('frontend.staticpages', compact('staticpage', 'bannerads'), 404);
    }

    /** Old link: the quotation PDF is now GET /orders/{orderid}/pdf. */
    public function downloadquotation($orderid)
    {
        return redirect('orders/' . (int) $orderid . '/pdf');
    }

    /**
     * GET /orders/{orderid}/pdf: invoice (or, for an unpaid quotation, quotation) as a PDF download.
     * The customer's own orders; a group admin may also download their group's quotations.
     */
    public function downloadpdf(Request $request, $orderid)
    {
        $user = $request->user();
        $order = HWCModel\OrderMaster::where('order_id', (int) $orderid)->first();

        $allowed = $order && ((int) $order->user_id === (int) $user->cust_id || Quotations::canView($user, $order));
        if (! $allowed) return $this->quotationNotFound();

        $isQuotation = (int) $order->order_type === 2 && (int) $order->quotation_status !== 1;
        if ($isQuotation) {
            Quotations::dropInvalidCoupon($order); // the PDF shows what the customer will pay
        }
        $number = $order->displayNumber(); // same number as the emails / admin ("Q" while an open quotation)

        $lines = HWCModel\OrderDetails::where('order_id', $order->order_id)->get();
        $countries = HWCModel\Country::whereIn('countrycode', array_filter([$order->ship_country, $order->bill_country]))->pluck('countryname', 'countrycode');
        $logoPath = public_path('frontend/images/logo.png');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.order', [
            'order' => $order,
            'lines' => $lines,
            'isQuotation' => $isQuotation,
            'number' => $number,
            'settings' => HWCModel\Settings::where('id', 1)->first(),
            'deliveryMethod' => (string) HWCModel\ShippingMethods::where('Id', $order->ship_method)->value('EnName'),
            'shipCountry' => $countries[$order->ship_country] ?? $order->ship_country,
            'billCountry' => $countries[$order->bill_country] ?? $order->bill_country,
            'validUntil' => $isQuotation ? Quotations::expiresAt($order) : null,
            // Embedded, so the PDF never fetches a URL.
            'logo' => is_file($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : null,
        ])->setPaper('a4')
            // Embed only the characters used (the whole DejaVu font made a 1-page PDF ~860 KB).
            ->setOption('enable_font_subsetting', true);

        return $pdf->download(($isQuotation ? 'Quotation-' : 'Invoice-') . $number . '.pdf');
    }

    public function personalInfo(Request $request)
    {
        $customer = auth()->user();
        return view('frontend.customer.personalinfo', compact('customer'));
    }

    public function updatepersonalinfo(Request $request)
    {
        $user = $request->user();
        $dob = $request->input('accountDob', null);
        HWCModel\Customer::where('cust_id', $user->cust_id)
            ->update(['cust_firstname' => trim($request->cust_firstname), 'cust_lastname' => trim($request->cust_lastname), 'cust_dob' => !empty($dob) ? Carbon::parse($dob)->format('Y-m-d') : null]);
        return redirect()->back()->with('success', 'Your profile details have been updated successfully.');
    }

    public function address(Request $request)
    {
        $user = $request->user();
        $customer = HWCModel\Customer::where('cust_id', $user->cust_id)->first();
        $countries = HWCModel\Country::select('countryid as id', 'countryname as name', 'countrycode', 'phonecode')->where([['country_status', '=', 1], ['phonecode', '>', 0]])->orderBy('countryname')->get();
        return view('frontend.customer.address', compact('customer', 'countries'));
    }

    public function updateAddress(Request $request)
    {
        $user = $request->user();
        $phone = $request->cust_countrycode . $request->cust_phone;
        HWCModel\Customer::where('cust_id', $user->cust_id)->update(['cust_firstname' => $request->cust_firstname, 'cust_lastname' => $request->cust_lastname, 'cust_address1' => $request->cust_address1, 'cust_address2' => $request->cust_address2, 'cust_city' => $request->cust_city, 'cust_state' => $request->cust_state, 'cust_country' => $request->cust_country, 'cust_zip' => $request->cust_zip, 'cust_phone' => $phone, 'cust_company' => $request->cust_company, 'cust_countrycode' => $request->cust_countrycode]);
        return redirect()->back()->with('success', 'Your address have been updated successfully.');
    }

    public function changePassword(Request $request){
        return view('frontend.customer.changepassword');
    }

    public function updatePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'old_password' => ['required', 'string', 'current_password:web'],
            'new_password' => ['required', 'string', 'min:6', 'different:old_password'],
            'confirm_password' => ['required', 'same:new_password'],
        ], [
            'old_password.current_password' => 'Invalid Old Password!',
            'new_password.different' => 'The new password must be different from the old password.',
            'confirm_password.same' => 'The new password and confirm password do not match.',
        ]);

        // The change-password view shows session('failure'), not $errors
        if ($validator->fails()) {
            return redirect()->back()->with('failure', $validator->errors()->first());
        }

        /** @var HWCModel\Customer $user */
        $user = $request->user();

        // Not trimmed: login checks the password exactly as typed
        $user->forceFill(['cust_password' => Hash::make($request->new_password)])->save();

        // Sign out every other device: CheckStatus logs out sessions flagged is_log_off.
        // This session stays signed in.
        HWCModel\UserLoggedDevices::where([
            ['user_id', '=', $user->cust_id],
            ['session_id', '!=', $request->session()->getId()],
        ])->update(['is_log_off' => 1]);

        return redirect()->back()->with('success', 'Your password has been changed successfully. You have been logged out of all other devices.');
    }

    /** GET /orders/info/{orderid}: one of the signed-in customer's own orders. */
    public function orderdetails(Request $request, $orderid)
    {
        $id = 'myorders';

        $orders = HWCModel\OrderMaster::where('order_id', (int) $orderid)->where('user_id', $request->user()->cust_id)->first();
        if (! $orders) {
            $getPageNotFoundContent = getPageNotFoundContent('page-not-found');
            $staticpage = $getPageNotFoundContent['staticPage'];
            $bannerads = $getPageNotFoundContent['bannerAds'];
            return response()->view('frontend.staticpages', compact('staticpage', 'bannerads'), 404);
        }

        $orderdetails = HWCModel\OrderDetails::where('order_id', $orders->order_id)->get();

        // Loaded once for all lines (the view used to query per line).
        $products = HWCModel\Product::whereIn('Id', $orderdetails->pluck('prod_id')->filter()->unique())
            ->get(['Id', 'Image', 'UniqueKey', 'Price'])->keyBy('Id');
        $deliveries = HWCModel\OrderDeliveryDetails::where('order_id', $orders->order_id)
            ->get(['detail_id', 'prod_id', 'status', 'quantity'])->groupBy('detail_id');

        $countries = HWCModel\Country::whereIn('countrycode', array_filter([$orders->ship_country, $orders->bill_country]))->get()->keyBy('countrycode');
        $shipCountryData = $countries[$orders->ship_country] ?? null;
        $billCountryData = $countries[$orders->bill_country] ?? null;

        $shippinginfo = (string) HWCModel\ShippingMethods::where('Id', $orders->ship_method)->value('EnName');
        $coupondata = $orders->discount_id > 0 ? HWCModel\Couponcode::where('id', $orders->discount_id)->first() : null;

        return view('frontend.customer.orderdetails', compact('orders', 'id', 'orderdetails', 'shipCountryData', 'billCountryData',
            'products', 'deliveries', 'shippinginfo', 'coupondata'));
    }

    /**
     * GET /favourite-products?page=N (auth): the customer's favourite list, newest favourite first,
     * 20 per page (includes/pagination.blade.php). Hearts toggle via toggleFavourite() in layouts/app.blade.php;
     * removing an item deletes its row (and reloads the page when that empties it).
     */
    public function favouriteProducts()
    {
        $customerId = (int) auth()->id();

        // One row per product (a product can have more than one fav_products row), with its latest favourite id.
        $favourites = DB::table('fav_products')
            ->select('prod_id', DB::raw('MAX(Id) as fav_id'))
            ->where('cust_id', $customerId)
            ->groupBy('prod_id');

        $products = HWCModel\Product::query()
            ->joinSub($favourites, 'fav', 'fav.prod_id', '=', 'products.Id')
            ->select('products.*', 'fav.fav_id')
            ->where('products.ProdStatus', 1)
            // has_variants: one query for the whole batch instead of one per row in the view
            ->withExists(['variants as has_variants' => fn ($q) => $q->where('Status', 1)])
            ->orderByDesc('fav.fav_id')
            ->paginate($this->paginationLength)
            ->withQueryString();

        if ($redirect = $this->redirectPastLastPage($products)) return $redirect;

        // Every product on this page is a favourite; the heart partial checks ids against this list.
        $favproducts = $products->pluck('Id')->all();

        return view('frontend.customer.favouriteproducts', compact('products', 'favproducts'));
    }

    /**
     * POST /addtofavorite (prodid) - used by toggleFavourite() in layouts/app.blade.php.
     *
     * Logged in: adds the product to the customer's favourites.
     * Guest: remembers the product and the page, and answers 401 with the login URL.
     * After sign-in, LoginController::logincheck adds the product and returns to that page.
     */
    public function addtofavorite(Request $request)
    {
        $product = HWCModel\Product::where(['Id' => (int) $request->input('prodid'), 'ProdStatus' => 1])
            ->select('Id', 'EnName')
            ->first();

        if (! $product) {
            return response()->json(['status' => false, 'message' => 'Product is not available.'], 404);
        }

        if (! auth()->check()) {
            // Page to come back to, relative to the site root (same format as returnurl elsewhere).
            // Only this site's own URLs are kept; anything else falls back to the home page.
            $previous = url()->previous();
            $root = url('/');
            $returnUrl = str_starts_with($previous, $root) ? ltrim(substr($previous, strlen($root)), '/') : '';

            session([
                'pending_favourite' => ['product_id' => $product->Id, 'at' => time()],
                'returnurl' => $returnUrl !== '' ? $returnUrl : '/',
            ]);

            return response()->json([
                'status' => false,
                'login_required' => true,
                'message' => 'Please login to add items to your favourite list.',
                'redirect' => route('login'),
            ], 401);
        }

        HWCModel\FavouriteProducts::addForCustomer((int) auth()->id(), $product->Id);

        return response()->json([
            'status' => true,
            'message' => '"' . $product->EnName . '" has been added to your favourite list.',
        ]);
    }

    /**
     * POST /removefromfavorite (prodid) - the favourite heart's "un-favourite" (toggleFavourite() in layouts/app.blade.php).
     * The favourites list page keeps using GET removefavproduct/{id}, which redirects back to that page.
     */
    public function removefromfavorite(Request $request)
    {
        if (! auth()->check()) {
            return response()->json([
                'status' => false,
                'login_required' => true,
                'message' => 'Please login to manage your favourite list.',
                'redirect' => route('login'),
            ], 401);
        }

        $productId = (int) $request->input('prodid');
        HWCModel\FavouriteProducts::where(['cust_id' => auth()->id(), 'prod_id' => $productId])->delete();

        $name = HWCModel\Product::where('Id', $productId)->value('EnName');

        return response()->json([
            'status' => true,
            'message' => ($name ? '"' . $name . '"' : 'Item') . ' has been removed from your favourite list.',
        ]);
    }

    public function removefavproduct($id)
    {
        $customerid = 0;
        if (auth()->check()) {
            $customerid = auth()->id();
        }
        if ($customerid > 0) {
            HWCModel\FavouriteProducts::where('cust_id', '=', $customerid)->where('prod_id', '=', $id)->delete();
            return redirect('favourite-products')->with('success', 'Item successfully removed from your favourite list!');
        } else {
            return redirect('/');
        }
    }
}
