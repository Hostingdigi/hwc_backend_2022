<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An overseas shipping zone (Admin > International Shipping Methods, module 31). Checkout finds the
 * zone of the delivery country (App\Services\ShippingZones) and prices the parcel:
 *   - up to 30 kg: ShipCost, a list of "max kg:price" bands ("0.5:10.66,1:11.13,...,30:77.40");
 *   - over 30 kg: weight x PriceRange70 (to 70 kg), PriceRange300 (to 300 kg) or PriceRange99999;
 *   - free when the subtotal reaches FreeShippingCost (0 = never).
 * CountriesList is a comma list of country.countryid. Status: 0 inactive, 1 active, 2 deleted.
 */
class InternationalShipping extends Model
{
    public $table = 'international_shipping_methods';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'Inactive'];

    /** ShipCost has to reach this weight: heavier parcels use the per-kg rates. */
    public const BAND_LIMIT_KG = 30;

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('Status', '!=', self::DELETED);
    }

    /** @return int[] */
    public function countryIds(): array
    {
        return self::parseIds($this->CountriesList);
    }

    /** @return int[] */
    public static function parseIds($list): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $list)))));
    }

    /**
     * ShipCost as [[max kg, price], ...] in the stored order; null when a band is not "number:number".
     */
    public static function bands($shipCost): ?array
    {
        $bands = [];
        foreach (preg_split('/[\s,]+/', trim((string) $shipCost), -1, PREG_SPLIT_NO_EMPTY) as $band) {
            if (!preg_match('/^(\d+(?:\.\d+)?):(\d+(?:\.\d+)?)$/', $band, $m)) {
                return null;
            }
            $bands[] = [(float) $m[1], (float) $m[2]];
        }

        return $bands;
    }
}
