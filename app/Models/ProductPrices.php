<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A product's price for a customer group (table product_prices). Price uses the Status 1 row of the
 * customer's group; admin delete sets Status 2.
 */
class ProductPrices extends Model
{
    use HasFactory;

    protected $table = 'product_prices';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('Status'), '!=', self::DELETED);
    }
}
