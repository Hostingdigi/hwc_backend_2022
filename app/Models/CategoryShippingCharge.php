<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A group of categories with a fixed delivery charge (table category_shipping_charges), managed in
 * admin > Category Shipping Charges. The app's checkout replaces the delivery cost with the sum of
 * the groups the cart's products fall in (each group counted once), except for self collection.
 *
 * status: 1 = in use; 0 = an older version, replaced by an edit (edits save a new row);
 * 2 = deleted. Only status 1 is ever charged.
 */
class CategoryShippingCharge extends Model
{
    use HasFactory;
    protected $fillable = ['name', 'category_ids', 'amount', 'status'];

    public const ACTIVE = 1;
    public const REPLACED = 0;
    public const DELETED = 2;

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE);
    }

    /** @return list<string> the category ids as stored (the same strings FIND_IN_SET compares) */
    public function categoryIdList(): array
    {
        return array_values(array_filter(explode(',', (string) $this->category_ids), 'strlen'));
    }

    /**
     * Ids of the active groups holding the categories of these products, in a fixed number of
     * queries. Same result as the per-product lookup it replaces: a product counts only if its
     * category row exists, and a category in two groups uses the first (lowest id).
     *
     * @param  iterable<int|string>  $productIds
     * @return list<int>
     */
    public static function groupIdsForProducts(iterable $productIds): array
    {
        $productIds = collect($productIds)->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (!$productIds) {
            return [];
        }

        $types = Product::whereIn('Id', $productIds)->pluck('Types')->map(fn ($t) => (string) $t)->unique();
        $existing = Category::whereIn('TypeId', $types->all())->pluck('TypeId')->map(fn ($id) => (string) $id)->all();
        $types = $types->filter(fn ($t) => in_array($t, $existing, true));
        if ($types->isEmpty()) {
            return [];
        }

        $groups = static::active()->orderBy('id')->get(['id', 'category_ids']);
        $ids = [];
        foreach ($types as $type) {
            $group = $groups->first(fn ($g) => in_array($type, $g->categoryIdList(), true));
            if ($group) {
                $ids[$group->id] = (int) $group->id;
            }
        }

        return array_values($ids);
    }
}
