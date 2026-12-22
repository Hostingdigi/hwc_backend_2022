<?php

namespace App\Services;

use App\Models\CouponCodeUsage;
use App\Models\Couponcode;
use App\Models\Customer;
use App\Models\OrderMaster;
use App\Models\PaymentSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quotation rules in one place (details page, approval, payment, PDF):
 * a quotation is an order_master row with order_type 2; quotation_status 1 once paid (converted).
 */
class Quotations
{
    /** Quotations created before this are not payable online (from the old system). */
    private const PAYABLE_FROM = '2022-12-31 00:00:01';

    /** The customer's own quotation, or (for a group admin) one from their group. */
    public static function canView(Customer $user, ?OrderMaster $order): bool
    {
        if (! $order || (int) $order->order_type !== 2) {
            return false;
        }

        return (int) $order->user_id === (int) $user->cust_id || $user->isGroupAdminOf($order);
    }

    /** Quotations expire PaymentSettings.quotation_expiry_day days after they were created. */
    public static function expiresAt(OrderMaster $order): Carbon
    {
        return Carbon::parse($order->created_at)->addDays((int) PaymentSettings::value('quotation_expiry_day'));
    }

    /** Quotations created before this moment have expired (the same rule as isExpired, for queries). */
    public static function expiredBefore(): Carbon
    {
        return Carbon::now()->subDays((int) PaymentSettings::value('quotation_expiry_day'))->max(Carbon::parse(self::PAYABLE_FROM));
    }

    public static function isExpired(OrderMaster $order): bool
    {
        return self::expiresAt($order)->isPast() || (string) $order->created_at < self::PAYABLE_FROM;
    }

    /** A member of a group that has an admin may pay only once the admin approved. */
    public static function awaitingApproval(Customer $user, OrderMaster $order): bool
    {
        $isMember = (int) $order->user_id === (int) $user->cust_id && (int) $user->group_admin === 0;

        return $isMember
            && (int) $order->group_admin_approval !== 1
            && Customer::where('cust_type', $user->cust_type)->where('group_admin', '>', 0)->exists();
    }

    /**
     * Why this customer cannot pay this quotation now, or null when they can.
     * Paid at the quoted prices and totals (that is the point of a quotation), except a coupon
     * discount: when the coupon has since been de-activated, deleted or has expired, the discount
     * is taken off first (dropInvalidCoupon). Every web and app payment path checks here.
     */
    public static function whyNotPayable(Customer $user, ?OrderMaster $order): ?string
    {
        if (! self::canView($user, $order)) {
            return 'Quotation not found.';
        }
        if ((int) $order->quotation_status === 1 || (int) $order->order_status !== 0) {
            return 'This quotation has already been paid.';
        }
        if (self::isExpired($order)) {
            return 'This quotation has expired. Please request a new quotation.';
        }
        if (self::awaitingApproval($user, $order)) {
            return 'This quotation is waiting for approval from your group admin.';
        }
        if ((float) $order->payable_amount <= 0 || ! $order->details()->exists()) {
            return 'This quotation cannot be paid online. Please contact us.';
        }

        self::dropInvalidCoupon($order);

        return null;
    }

    /**
     * Removes the coupon discount from an unpaid quotation whose coupon is no longer usable
     * (de-activated, deleted, or past its validity date): the total goes back up by the discount
     * (rounded up to 5 cents like every order total), the coupon is unlinked and its use (recorded
     * when the quotation was made) is released. Updates $order too. Returns true when it changed.
     *
     * Only status and validity are checked: who may use the coupon and its usage limit were checked
     * when the quotation was made (and that use is counted against the limit).
     */
    public static function dropInvalidCoupon(OrderMaster $order): bool
    {
        if ((int) $order->order_type !== 2 || (int) $order->order_status !== 0
            || (int) $order->discount_id <= 0 || (float) $order->discount_amount <= 0) {
            return false;
        }

        $coupon = Couponcode::find($order->discount_id);
        $usable = $coupon && (int) $coupon->status === 1
            && $coupon->validity && strtotime($coupon->validity) >= strtotime(date('Y-m-d'));
        if ($usable) {
            return false;
        }

        $discount = (float) $order->discount_amount;
        $payable = (float) app(OrderServices::class)->roundDecimal(number_format((float) $order->payable_amount + $discount, 2, '.', ''));

        DB::transaction(function () use ($order, $payable) {
            OrderMaster::where('order_id', $order->order_id)->where('order_status', 0)
                ->update(['payable_amount' => $payable, 'discount_amount' => 0, 'discount_id' => 0]);
            CouponCodeUsage::where(['coupon_id' => $order->discount_id, 'order_id' => $order->order_id])->delete();
        });

        Log::info('QUOTATION COUPON REMOVED', [
            'order_id' => $order->order_id, 'coupon_id' => $order->discount_id,
            'reason' => match (true) {
                ! $coupon, (int) $coupon->status === Couponcode::DELETED => 'deleted',
                (int) $coupon->status === Couponcode::INACTIVE => 'inactive',
                default => 'expired',
            },
            'discount' => $discount, 'payable_amount' => $payable,
        ]);

        $order->payable_amount = $payable;
        $order->discount_amount = 0;
        $order->discount_id = 0;

        return true;
    }
}
