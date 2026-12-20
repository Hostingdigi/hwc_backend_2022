<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CartDetail;
use App\Models\CouponCodeUsage;
use App\Models\Couponcode;
use App\Models\Customer;
use App\Models\Product;

/**
 * Discount coupons on the web checkout: the rules in one place, always for the signed-in customer and
 * their own cart (nothing is taken from the browser).
 *
 * Rules (unchanged from the old applycouponcode):
 *  - active (status 1) and not past its validity date;
 *  - category_id / brand_id > 0: every product in the cart must be in that category / brand;
 *  - customer_id > 0: only that customer;
 *  - customer_type 3 (no customer_id): only group admins;
 *  - usage limit nooftimes: per customer (customer_type 1 and 3) or in total (customer_type 2).
 *
 * The applied coupon lives in the session (couponcode, discount, discounttype, discounttext);
 * CartServices::getDiscount() turns it into the discount amount.
 */
class Coupons
{
    private const SESSION_KEYS = ['couponcode', 'discount', 'discounttype', 'discounttext'];

    /** @return array{ok: bool, coupon: ?Couponcode, error: ?string} */
    public static function check(Customer $customer, string $code): array
    {
        $fail = fn (string $error) => ['ok' => false, 'coupon' => null, 'error' => $error];

        $code = trim($code);
        // Active or expired (status 2, set by coupons:expire), so an expired code says so
        $coupon = $code === '' ? null : Couponcode::where('coupon_code', $code)
            ->whereIn('status', [Couponcode::ACTIVE, Couponcode::EXPIRED])->orderBy('status')->first();
        if (! $coupon) {
            return $fail('Invalid Coupon Code!');
        }

        if ((int) $coupon->status === Couponcode::EXPIRED || ! $coupon->validity || strtotime($coupon->validity) < strtotime(date('Y-m-d'))) {
            return $fail('Coupon Code Expired!');
        }

        // Only this customer's own cart, from the database.
        $productIds = CartDetail::forCustomer($customer->cust_id)->pluck('prod_id')->unique();
        if ($productIds->isEmpty()) {
            return $fail('Your cart is empty.');
        }

        if ((int) $coupon->customer_id > 0 && (int) $coupon->customer_id !== (int) $customer->cust_id) {
            return $fail('Invalid Coupon Code!'); // someone else's personal coupon: do not reveal it exists
        }

        if ((int) $coupon->customer_id === 0 && (int) $coupon->customer_type === 3 && (int) $customer->group_admin !== 1) {
            return $fail('Invalid Coupon Code!'); // group admins only
        }

        if ((int) $coupon->category_id > 0
            && Product::whereIn('Id', $productIds)->where('ProdStatus', 1)->where('Types', $coupon->category_id)->count() !== $productIds->count()) {
            $name = Category::where('TypeId', $coupon->category_id)->value('EnName');
            return $fail('This coupon is only valid when every item in your cart is from ' . ($name ? '"' . $name . '"' : 'one category') . '.');
        }

        if ((int) $coupon->brand_id > 0
            && Product::whereIn('Id', $productIds)->where('ProdStatus', 1)->where('Brand', $coupon->brand_id)->count() !== $productIds->count()) {
            $name = Brand::where('BrandId', $coupon->brand_id)->value('EnName');
            return $fail('This coupon is only valid when every item in your cart is from ' . ($name ? '"' . $name . '"' : 'one brand') . '.');
        }

        $usage = match ((int) $coupon->customer_type) {
            1, 3 => CouponCodeUsage::where(['coupon_id' => $coupon->id, 'customer_id' => $customer->cust_id])->count(),
            2 => CouponCodeUsage::where('coupon_id', $coupon->id)->count(),
            default => 0,
        };
        if ((int) $coupon->nooftimes <= $usage) {
            return $fail('Coupon Code Usage Limit Exceeded!');
        }

        return ['ok' => true, 'coupon' => $coupon, 'error' => null];
    }

    /** Puts a checked coupon in the session (what CartServices::getDiscount() reads). */
    public static function apply(Couponcode $coupon): void
    {
        $percent = (int) $coupon->discount_type === 1;

        session([
            'couponcode' => $coupon->coupon_code,
            'discount' => (float) $coupon->discount,
            'discounttype' => $percent ? 1 : 2,
            'discounttext' => $percent
                ? rtrim(rtrim(number_format((float) $coupon->discount, 2), '0'), '.') . '%'
                : 'S$' . number_format((float) $coupon->discount, 2),
        ]);
    }

    public static function clear(): void
    {
        session()->forget(self::SESSION_KEYS);
    }

    /**
     * Before checkout / payment: drops the session coupon when it is no longer valid (expired, limit
     * reached, cart changed...). Returns why, or null when there is no coupon or it is still valid.
     */
    public static function revalidate(?Customer $customer): ?string
    {
        $code = (string) session('couponcode', '');
        if ($code === '') {
            return null;
        }

        $result = $customer ? self::check($customer, $code) : ['ok' => false, 'error' => 'Please login to use coupon code!'];
        if ($result['ok']) {
            self::apply($result['coupon']); // refresh amount / type in case the admin changed the coupon
            return null;
        }

        self::clear();

        return 'Your coupon "' . $code . '" was removed: ' . $result['error'];
    }
}
