<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Shipping countries (Admin > Shipping Countries, module 29). Checkout and the apps list the active
 * ones (country_status 1) and look a country up by countrycode, which orders (order_master
 * ship_country / bill_country, order_delivery_info.ship_country) store; customers (cust_country) and
 * international zones store countryid. So a country is never really deleted (country_status 2) and its code does not change
 * once used. taxtitle / taxpercentage: the tax charged on orders shipped there.
 */
class Country extends Model
{
    protected $table = 'country';

    protected $primaryKey = 'countryid';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'Inactive'];

    /** Checkout's local (Singapore) rules depend on this code. */
    public const HOME = 'SG';

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('country_status', '!=', self::DELETED);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('country_status', self::ACTIVE);
    }

    public function isHome(): bool
    {
        return strtoupper((string) $this->countrycode) === self::HOME;
    }

    /** Whether orders store this country's code (it must not change then: they look it up by code). */
    public function codeInUse(): bool
    {
        $code = (string) $this->getOriginal('countrycode');
        if ($code === '') {
            return false;
        }

        return DB::table('order_master')->where('ship_country', $code)->orWhere('bill_country', $code)->exists()
            || DB::table('order_delivery_info')->where('ship_country', $code)->exists();
    }
}
