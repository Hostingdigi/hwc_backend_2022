<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A customer group (table groups). Customers point at one with customer_master.cust_type.
 * Price adjustment: type (up / discount) x DiscountValue x DiscountType (SGD / %), see Price.
 * Status 2 = deleted: the row is kept for reference, but no page lists it and no price uses it.
 */
class CustomerGroup extends Model
{
    protected $table = 'groups';

    protected $primaryKey = 'Id';

    protected $fillable = ['GroupTitle', 'type', 'DiscountValue', 'DiscountType', 'Status'];

    /** "General Members": every new customer's group. Cannot be deleted. */
    public const DEFAULT_ID = 1;

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;
    /** Statuses an admin can choose (DELETED only comes from Delete) */
    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public const TYPE_UP = 1;
    public const TYPE_DISCOUNT = 2;
    public const TYPES = [self::TYPE_UP => 'Up', self::TYPE_DISCOUNT => 'Discount'];

    public const UNIT_SGD = 1;
    public const UNIT_PERCENT = 2;
    public const UNITS = [self::UNIT_SGD => 'SGD', self::UNIT_PERCENT => '%'];

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('Status', '!=', self::DELETED);
    }

    /** Ids of deleted groups, as a subquery: whereNotIn('GroupId', CustomerGroup::deletedIds()) */
    public static function deletedIds(): Builder
    {
        return static::query()->where('Status', self::DELETED)->select('Id');
    }

    public function isDefault(): bool
    {
        return (int) $this->Id === self::DEFAULT_ID;
    }

    /** e.g. "Discount 10 %" or "Up 5 SGD" */
    public function adjustmentLabel(): string
    {
        return (self::TYPES[(int) $this->type] ?? '') . ' ' . $this->DiscountValue . ' ' . (self::UNITS[(int) $this->DiscountType] ?? '');
    }
}
