<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Delivery choices at checkout (table shipping_methods). Orders keep the chosen Id in
 * order_master.ship_method, so rows are never removed: delete sets Status 2.
 *
 * How checkout treats a Singapore (local) method depends on its name (CartController, Cart):
 *  - "Ninja Van Delivery" in the name: paid delivery, priced by weight from Local Shipping rates,
 *    and hidden once the order reaches the free delivery amount;
 *  - "Free" in the name: free delivery, shown only once the order reaches that amount;
 *  - anything else (self collection): free, always shown.
 * The app does the same by Id: 6 is the paid delivery, 5 the free one (from FreeShipCost).
 */
class ShippingMethods extends Model
{
    use HasFactory;
    public $table = 'shipping_methods';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    public const STATUSES = [self::INACTIVE => 'In-Active', self::ACTIVE => 'Active'];

    public const LOCAL = 0;
    public const INTERNATIONAL = 1;

    public const TYPES = [self::LOCAL => 'Local (Singapore)', self::INTERNATIONAL => 'International'];

    /** Name words checkout looks for (see the class comment). */
    public const PAID_WORDS = 'Ninja Van Delivery';
    public const FREE_WORD = 'Free';

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('Status', '!=', self::DELETED);
    }

    /** What checkout does with this method, in words, for the admin. */
    public static function checkoutRole(int $type, string $name): string
    {
        if ($type === self::INTERNATIONAL) {
            return 'Overseas addresses; priced by International Shipping zones';
        }
        if (str_contains($name, self::PAID_WORDS)) {
            return 'Paid delivery (Local Shipping rates by weight); hidden once the order reaches free delivery';
        }
        if (stripos($name, self::FREE_WORD) !== false) { // checkout matches it with LIKE (any case)
            return 'Free delivery; shown only once the order reaches the free delivery amount';
        }

        return 'Free (e.g. self collection); always shown';
    }
}
