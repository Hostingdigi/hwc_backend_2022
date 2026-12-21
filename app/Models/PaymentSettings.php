<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;

/**
 * Site-wide payment and charge settings: one row, id 1 (Admin > Payment Configuration, module 26).
 * Read it with PaymentSettings::current() (one query per request: prices read the discounts for
 * every product).
 *
 * Not read by the site: paypal_url, paypal_email, paypal_max_amount, auth_max_amount, shipping_cost
 * (PayPal and the other gateways are set up in Admin > Payment Methods; delivery charges come from
 * the shipping methods).
 */
class PaymentSettings extends Model
{
    public $table = 'paymentsettings';

    public const ROW_ID = 1;

    /** Box size => column of the overseas packaging fee per box (Cart::getPackagingFee) */
    public const BOX_FEES = [
        'P' => 'P_package_fee',
        'XXL' => 'XXL_package_fee',
        'XL' => 'XL_package_fee',
        'L' => 'L_package_fee',
        'M' => 'M_package_fee',
        'S' => 'S_package_fee',
        'XS' => 'XS_package_fee',
        'XXS' => 'XXS_package_fee',
    ];

    /** Replaced by the amount still needed in the free shipping messages */
    public const AMOUNT_PLACEHOLDER = '{amount}';

    protected static function booted(): void
    {
        // The next current() reads the saved values
        static::saved(fn () => Once::flush());
    }

    /** The settings row, read once per request (null if it is missing). */
    public static function current(): ?self
    {
        return once(fn () => static::find(self::ROW_ID));
    }
}
