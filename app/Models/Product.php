<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use HasFactory;	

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
