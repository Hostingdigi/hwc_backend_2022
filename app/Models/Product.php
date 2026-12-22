<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A product (table products). Orders, carts and reviews point at it by id, so a product is never
 * removed: admin delete sets ProdStatus 2. The shop shows only ProdStatus 1 (see ofActiveBrand too).
 */
class Product extends Model
{
    use HasFactory;

	protected $primaryKey = 'Id';

	public const INACTIVE = 0;

	public const ACTIVE = 1;

	public const DELETED = 2;

	public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

	public const IMAGE_FOLDER = 'uploads/product';

	/** Shipping box sizes (products.ShippingBox, product_options.ShippingBox); '0' = not set. */
	public const SHIPPING_BOXES = [
		'XXS' => 'XXS (L33.7cm X W18.2cm X H10cm)',
		'XS' => 'XS (L33.6cm X W32cm X H5.2cm)',
		'S' => 'S (L33.7cm X W32.2cm X H18cm)',
		'M' => 'M (L33.7cm X W32.2cm X H34.5cm)',
		'L' => 'L (L41.7cm X W35.9cm X H36.9cm)',
		'XL' => 'XL (L48.1cm X W40.4cm X H38.9cm)',
		'XXL' => 'XXL (L54.1cm X W44.4cm X H40.9cm)',
		'P' => 'P (Pallet Size)',
	];

	public function scopeNotDeleted(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
	{
		return $query->where($query->qualifyColumn('ProdStatus'), '!=', self::DELETED);
	}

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

	/** Ids of the Active brands, for isSellable() on loaded products (queries use ofActiveBrand / activeBrandSql). */
	public static function activeBrandIds(): array
	{
		// once(): one query per request (reset between requests and tests); keys for isset() lookups
		return once(fn () => Brand::where('BrandStatus', Brand::ACTIVE)->pluck('BrandId')->mapWithKeys(fn ($id) => [(int) $id => true])->all());
	}

	/** Forget activeBrandIds() after a brand's status changes (Brand saved event, admin bulk updates). */
	public static function clearBrandCache(): void
	{
		\Illuminate\Support\Once::flush();
	}

	/**
	 * SQL condition: the product has no brand (0/NULL), or its brand exists and is Active. A brand
	 * id with no brands row (a brand removed by the old hard delete) is hidden like a deleted brand.
	 * Part of the same query (brands primary key lookup), so it adds no query and can't go stale.
	 * $table: the products table or its alias.
	 */
	public static function activeBrandSql(string $table = 'products'): string
	{
		return "(IFNULL(`{$table}`.`Brand`, 0) = 0 OR EXISTS (SELECT 1 FROM `brands` WHERE `brands`.`BrandId` = `{$table}`.`Brand` AND `brands`.`BrandStatus` = " . Brand::ACTIVE . '))';
	}

	/** Leave out products whose brand is inactive, deleted or missing (see activeBrandSql). */
	public function scopeOfActiveBrand(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
	{
		return $query->whereRaw(self::activeBrandSql($query->getModel()->getTable()));
	}

	/** Shown and sold: active, and no brand or an Active brand (as activeBrandSql). */
	public function isSellable(): bool
	{
		$brand = (int) $this->Brand;

		return (int) $this->ProdStatus === 1 && ($brand === 0 || isset(self::activeBrandIds()[$brand]));
	}

	/**
	 * Of the given product ids, the ones that have an Active option (as id => true). Such a
	 * product must be bought with one of its options: a cart line without an option (added
	 * while every option was switched off) can't be ordered.
	 */
	public static function idsWithActiveOptions(array $productIds): array
	{
		$productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
		if (!$productIds) {
			return [];
		}

		return array_fill_keys(ProductOptions::whereIn('Prod', $productIds)->where('Status', ProductOptions::ACTIVE)
			->distinct()->pluck('Prod')->map(fn ($id) => (int) $id)->all(), true);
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
            ->where('ProdStatus', 1)
            ->whereRaw(self::activeBrandSql())
            ->groupBy('Types');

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
