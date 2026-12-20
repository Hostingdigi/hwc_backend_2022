<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount coupon (table coupon_code).
 *
 * status: 0 inactive, 1 active, 2 expired (set by coupons:expire after its validity date),
 * 3 deleted (the admin's Delete keeps the row, so orders can still show which coupon they used).
 * Only active coupons apply at checkout.
 */
class Couponcode extends Model
{
	protected $table = 'coupon_code';

	public const INACTIVE = 0;
	public const ACTIVE = 1;
	public const EXPIRED = 2;
	public const DELETED = 3;

	public const STATUSES = [
		self::ACTIVE => 'Active',
		self::INACTIVE => 'In-Active',
		self::EXPIRED => 'Expired',
	];

	public function usages(): HasMany
	{
		return $this->hasMany(CouponCodeUsage::class, 'coupon_id', 'id');
	}

	/** Every coupon except deleted ones: what the admin works with. */
	public function scopeNotDeleted(Builder $query): Builder
	{
		return $query->where('status', '!=', self::DELETED);
	}

	/** Active coupons whose validity date has passed (what coupons:expire changes). */
	public function scopeDueToExpire(Builder $query): Builder
	{
		return $query->where('status', self::ACTIVE)
			->whereNotNull('validity')
			->whereDate('validity', '<', now()->toDateString());
	}
}
