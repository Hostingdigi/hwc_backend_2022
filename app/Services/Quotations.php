<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\OrderMaster;
use App\Models\PaymentSettings;
use Illuminate\Support\Carbon;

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
     * Paid at the quoted prices and totals (that is the point of a quotation).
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

        return null;
    }
}
