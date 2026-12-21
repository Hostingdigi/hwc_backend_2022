<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Singapore delivery rates (Admin > Local Shipping Methods, module 30). Checkout (Cart, CartServices)
 * uses only the first active row by DisplayOrder (forCheckout()): its price for the parcel weight
 * (PriceRange5 / 15 / 30 / Above30), free once subtotal + GST reaches FreeShipCost. The other columns
 * (PriceRange1, Price, WeightTo, ...) are not used.
 * Status: 0 inactive, 1 active, 2 deleted.
 */
class LocalShipping extends Model
{
    public $table = 'local_shipping_methods';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'Inactive'];

    /** Price column => weight band shown in the admin */
    public const BANDS = [
        'PriceRange5' => 'Max 0.8m & 5Kg',
        'PriceRange15' => 'Max 1.2m & 15Kg',
        'PriceRange30' => 'Max 1.8m & 30Kg',
        'PriceRangeAbove30' => 'Above 30Kg',
    ];

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('Status', '!=', self::DELETED);
    }

    /** The row checkout prices Singapore orders with. */
    public static function forCheckout(): ?self
    {
        return static::where('Status', self::ACTIVE)->orderBy('DisplayOrder')->orderBy('Id')->first();
    }
}
