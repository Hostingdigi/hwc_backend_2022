<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A product's extra picture (table prod_gallery). The shop shows Status 1; admin delete sets Status 2. */
class ProductGallery extends Model
{
    use HasFactory;

    protected $table = 'prod_gallery';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('Status'), '!=', self::DELETED);
    }
}
