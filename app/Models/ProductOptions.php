<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A product option / variant (table product_options): its own title, price, stock and box size.
 * Admin delete sets Status 2. Deleted options are left out of every query (global scope), so the
 * shop, carts and pricing treat them as gone, as when they were removed from the table.
 */
class ProductOptions extends Model
{
    use HasFactory;

    protected $table = 'product_options';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    protected static function booted(): void
    {
        static::addGlobalScope('notDeleted', fn (Builder $query) => $query->where($query->qualifyColumn('Status'), '!=', self::DELETED));
    }
}
