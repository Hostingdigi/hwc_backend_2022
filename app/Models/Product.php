<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use HasFactory;	

	/**
	 * SQL condition a product must meet to be visible to the current punchout client:
	 * its brand is not hidden from the client (brands.hide_puchout_clients), or the
	 * product itself lists the client in show_for_puchout_clients (comma separated ids).
	 * Null when nothing is hidden. Only integers are put into the SQL.
	 */
	public static function punchoutVisibleSql(string $table = 'products'): ?string
	{
		$hidden = Brand::hiddenForPunchoutIds();
		if (!$hidden) {
			return null;
		}

		$clientId = Brand::punchoutClientId();
		$hiddenList = implode(',', array_map('intval', $hidden));

		return "(`{$table}`.`Brand` NOT IN ({$hiddenList})"
			. " OR FIND_IN_SET({$clientId}, REPLACE(IFNULL(`{$table}`.`show_for_puchout_clients`, ''), ' ', '')) > 0)";
	}

	/** Leave out products hidden from the current punchout client (see punchoutVisibleSql). */
	public function scopeVisibleToPunchout(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
	{
		$sql = self::punchoutVisibleSql($query->getModel()->getTable());

		return $sql ? $query->whereRaw($sql) : $query;
	}

	/** Leave only products hidden from the current punchout client. */
	public function scopeHiddenFromPunchout(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
	{
		$sql = self::punchoutVisibleSql($query->getModel()->getTable());

		return $sql ? $query->whereRaw("NOT {$sql}") : $query->whereRaw('1 = 0');
	}

	/** True when this product is hidden from the current punchout client. */
	public function isHiddenForPunchout(): bool
	{
		if (!in_array((int) $this->Brand, Brand::hiddenForPunchoutIds(), true)) {
			return false;
		}

		$shownFor = array_map('intval', array_map('trim', explode(',', (string) $this->show_for_puchout_clients)));

		return !in_array(Brand::punchoutClientId(), $shownFor, true);
	}

	public function variants()
    {
        return $this->hasMany(ProductOptions::class, 'Prod', 'Id');
    }

    public static function getcategories($searchCondition = '', $ispromo = 0)
    {
        $typeproducts = DB::table('products')->select('Types')
            ->whereRaw($searchCondition)
            ->where('ProdStatus', 1)->groupBy('Types');

        return DB::table('types')			
            ->joinSub($typeproducts, 'products', function ($join) {
                $join->on('types.TypeId', '=', 'products.Types');
            })->select('types.TypeId', 'types.ParentLevel')->pluck('TypeId')->toArray();
	}

	public function category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
	{
		return $this->belongsTo(Category::class, 'Types', 'TypeId');
	}

	public function brand(): \Illuminate\Database\Eloquent\Relations\BelongsTo
	{
		return $this->belongsTo(Brand::class, 'Brand', 'BrandId');
	}

	public function options(): \Illuminate\Database\Eloquent\Relations\HasMany
	{
		return $this->hasMany(ProductOptions::class, 'Prod', 'Id');
	}

	public function gallery(): \Illuminate\Database\Eloquent\Relations\HasMany
	{
		return $this->hasMany(ProductGallery::class, 'ProdId', 'Id');
	}

	public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
	{
		return $this->hasMany(ProductReviews::class, 'ProdId', 'Id');
	}
}
