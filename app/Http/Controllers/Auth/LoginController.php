<?php

namespace App\Http\Controllers\Auth;

use App\Http\Requests\CustomerLoginRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use App\Models\Customer;
use App\Models\UserLoggedDevices;
use App\Models as HWCModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Shows the Bootstrap login screen (resources/views/auth/login.blade.php).
 *
 * The form posts to route('logincheck') (CustomerController::logincheck), which
 * signs the customer in on the "web" guard with username or email, then merges
 * the guest cart and records the logged-in device. Logout stays on GET /logout.
 */
class LoginController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function logincheck(CustomerLoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // New session id (prevents session fixation). The CSRF token is kept, so the
        // guest cart stays linked to this session.
        $request->session()->regenerate();

        /** @var Customer $customer */
        $customer = $request->user();
        
        UserLoggedDevices::firstOrCreate([
            'user_id' => $customer->cust_id,
            'session_id' => $request->session()->getId(),
        ]);

        $this->restoreCart($request, $customer);
        $this->addPendingFavourite($request, $customer);

        if ($returnUrl = $request->session()->pull('returnurl')) return redirect(ltrim($returnUrl, '/'));
        return redirect()->intended($request->session()->has('cartdata') ? 'cart' : 'orders');
    }

    private function restoreCart(Request $request, Customer $customer): void
    {
        // One line per product + option: duplicates are merged and their quantities summed.
        HWCModel\CartDetail::mergeGuestCart($customer->cust_id);

        // Save what the guest added before signing in. Existing lines get the quantity added,
        // so no duplicates; the session cart is then rebuilt from cart_details below.
        HWCModel\CartDetail::saveSessionCart($customer->cust_id, $request->session()->get('cartdata', []));

        $cartRows = $customer->cartDetails()->with(['product', 'option'])->get();
        if ($cartRows->isEmpty()) return;

        $price = new \App\Models\Price();
        $cartdata = [];

        foreach ($cartRows as $row) {
            $product = $row->product;
            if (! $product || $product->Quantity <= 0) continue;

            $optionId = $row->prod_option_id;
            $option = $optionId > 0 ? $row->option : null;

            $unitPrice = $price->getDiscountPrice($row->prod_id)
                + ($option ? $price->getOptionPrice($row->prod_id, $optionId) : 0);
            $weight = $option ? $option->Weight : $product->Weight;

            $cartdata[] = [
                'productId' => $row->prod_id,
                'productName' => $product->EnName,
                'qty' => $row->prod_quantity,
                'price' => $unitPrice,
                'total' => $row->prod_quantity * $unitPrice,
                'image' => $product->Image,
                'productoption' => $option ? $option->Title : '',
                'option_id' => $optionId,
                'weight' => $weight,
                'productWeight' => $weight,
                'productcode' => $product->Code,
                'color' => $product->Color,
                'size' => $product->Size,
                'shippingbox' => $option ? $option->ShippingBox : $product->ShippingBox,
            ];
        }

        $request->session()->put('cartdata', $cartdata);
    }

    /**
     * A guest who clicked "favourite" was sent here to sign in (CustomerController::addtofavorite).
     * Add that product now and flash a message for the page they return to.
     * Ignored after 30 minutes, so an abandoned click doesn't surface on a later, unrelated login.
     */
    private function addPendingFavourite(Request $request, Customer $customer): void
    {
        $pending = $request->session()->pull('pending_favourite');
        if (! is_array($pending) || empty($pending['product_id'])) return;
        if (time() - (int) ($pending['at'] ?? 0) > 30 * 60) return;

        $product = HWCModel\Product::where(['Id' => (int) $pending['product_id'], 'ProdStatus' => 1])->ofActiveBrand()
            ->select('Id', 'EnName')
            ->first();
        if (! $product) return;

        HWCModel\FavouriteProducts::addForCustomer($customer->cust_id, $product->Id);

        $request->session()->flash('favourite_added', '"' . $product->EnName . '" has been added to your favourite list.');
    }

    public function logout(Request $request): RedirectResponse
    {
        // Remove this session's entry from the logged-in devices table.
        if (Auth::check()) {
            UserLoggedDevices::where([
                'user_id' => Auth::id(),
                'session_id' => $request->session()->getId()
            ])->delete();
        }

        Auth::logout();

        // Drop all session data and issue a new session id + CSRF token.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
