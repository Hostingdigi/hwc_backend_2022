<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FavouriteProducts extends Model
{
    use HasFactory;
	protected $table = 'fav_products';

	/** Add a product to a customer's favourites (no duplicates). */
	public static function addForCustomer(int $customerId, int $productId): void
	{
		$exists = static::where(['cust_id' => $customerId, 'prod_id' => $productId])->exists();
		if (! $exists) {
			static::insert(['cust_id' => $customerId, 'prod_id' => $productId]);
		}
	}
}
