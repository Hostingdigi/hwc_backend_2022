<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A brand's price change for one customer group (table brand_prices): Price is a percentage of the
 * product price, up (type 1) or off (type 2). Price reads the active row (Status 1) of the
 * customer's group; guests and the General Members group use group 1.
 * Status: 1 active, 0 inactive (also set when the customer group is deactivated), 2 deleted.
 */
class BrandPrice extends Model
{
    use HasFactory;
	protected $table = 'brand_prices';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public const UP = 1;
    public const DISCOUNT = 2;

    public const TYPES = [self::UP => 'Up', self::DISCOUNT => 'Discount'];

    /** customer group (groups.Id) whose prices guests and General Members get */
    public const GENERAL_GROUP = 1;

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('Status', '!=', self::DELETED);
    }
}
