<?php

namespace App\Services;

use App\Models\Couponcode;
use App\Models\CouponCodeUsage;
use App\Models\Customer;
use App\Models\Product;

/**
 * The coupon rules of POST /api/discountcoupon (CartMobileController), in one
 * place for API v2: active + not expired, every item in the coupon's category /
 * brand, customer-specific coupons only for that customer, customer_type 3 only
 * for group admins, and the usage limit (per customer for type 1, overall for
 * type 2).
 *
 * Used by API v2, by the v1 app's /api/discountcoupon and by MobileCheckoutQuote (so the
 * price the app is charged applies the same rules). The result's "reason" lets v1 keep its
 * old messages: invalid, expired, category, brand, customer, group_admin, limit.
 */
class CouponValidator
{
    /**
     * @param  int[]  $productIds
     * @return array{valid: bool, message: string, coupon: ?Couponcode, reason: ?string}
     */
    public function check(string $code, int $customerId, array $productIds): array
    {
        // Active or expired (status 2, set by coupons:expire), so an expired code says so
        $coupon = Couponcode::where('coupon_code', trim($code))
            ->whereIn('status', [Couponcode::ACTIVE, Couponcode::EXPIRED])->orderBy('status')->first();
        if (!$coupon) {
            return $this->invalid('Invalid coupon code.', 'invalid');
        }

        if ($coupon->customer_id > 0 && (int) $coupon->customer_id !== $customerId) {
            return $this->invalid('Invalid coupon code.', 'customer');
        }

        if ($coupon->customer_id == 0 && $coupon->customer_type == 3
            && (int) Customer::where('cust_id', $customerId)->value('group_admin') !== 1) {
            return $this->invalid('This coupon is only for group administrators.', 'group_admin');
        }

        if ((int) $coupon->status === Couponcode::EXPIRED || !$coupon->validity || strtotime($coupon->validity) < strtotime(date('Y-m-d'))) {
            return $this->invalid('This coupon has expired.', 'expired');
        }

        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        foreach (['category_id' => ['Types', 'category'], 'brand_id' => ['Brand', 'brand']] as $couponColumn => [$productColumn, $reason]) {
            if ($coupon->$couponColumn > 0) {
                $matching = Product::whereIn('Id', $productIds)->where($productColumn, $coupon->$couponColumn)->where('ProdStatus', 1)->count();
                if ($matching < count($productIds)) {
                    return $this->invalid('This coupon does not apply to every item in your cart.', $reason);
                }
            }
        }

        $usage = CouponCodeUsage::where('coupon_id', $coupon->id);
        if ($coupon->customer_type != 2) {
            $usage->where('customer_id', $customerId);
        }
        if ($coupon->nooftimes <= $usage->count()) {
            return $this->invalid('This coupon has reached its usage limit.', 'limit');
        }

        return ['valid' => true, 'message' => 'Coupon applied.', 'coupon' => $coupon, 'reason' => null];
    }

    private function invalid(string $message, string $reason): array
    {
        return ['valid' => false, 'message' => $message, 'coupon' => null, 'reason' => $reason];
    }
}
