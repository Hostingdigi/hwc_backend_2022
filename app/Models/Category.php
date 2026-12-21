<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Product categories (table types; Admin > Category, module 18). Up to 3 levels: ParentLevel is the
 * parent's TypeId, 0 at the top. The storefront opens a category at /category/{UniqueKey} (matched
 * case-insensitively) and products point at it with products.Types.
 * TypeStatus: 0 inactive, 1 active, 2 deleted.
 */
class Category extends Model
{
    use HasFactory;

    protected $table = 'types';

    protected $primaryKey = 'TypeId';

    public const INACTIVE = 0;

    public const ACTIVE = 1;

    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'Inactive'];

    public const MAX_DEPTH = 3;

    public const IMAGE_FOLDER = 'uploads/category';

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'ParentLevel', 'TypeId');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'ParentLevel', 'TypeId');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'Types', 'TypeId');
    }

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('TypeStatus', '!=', self::DELETED);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('TypeStatus', self::ACTIVE);
    }

    /** The active category with this URL key (any letter case), or null. */
    public static function findActiveByKey(string $key): ?self
    {
        return static::active()->whereRaw('LOWER(UniqueKey) = ?', [strtolower(trim($key))])->first();
    }

    /**
     * Every category that is not deleted, in tree order (parents before their children, by name), from
     * one query: TypeId => ['category' => Category, 'depth' => 1..3, 'path' => "Top > Sub"].
     */
    public static function tree(array $columns = ['TypeId', 'EnName', 'ParentLevel', 'TypeStatus']): array
    {
        $byParent = static::notDeleted()->orderBy('EnName')->get(array_unique(array_merge($columns, ['TypeId', 'EnName', 'ParentLevel'])))->groupBy('ParentLevel');
        $tree = [];

        $walk = function (int $parentId, int $depth, string $path) use (&$walk, &$tree, $byParent) {
            foreach ($byParent->get($parentId, []) as $category) {
                if (isset($tree[$category->TypeId]) || $depth > 10) {
                    continue; // loop in the data
                }
                $tree[$category->TypeId] = ['category' => $category, 'depth' => $depth, 'path' => $path === '' ? $category->EnName : $path . ' > ' . $category->EnName];
                $walk((int) $category->TypeId, $depth + 1, $tree[$category->TypeId]['path']);
            }
        };
        $walk(0, 1, '');

        return $tree;
    }

    public static function imageUrl(?string $file): ?string
    {
        return $file ? asset(self::IMAGE_FOLDER . '/' . rawurlencode($file)) : null;
    }
}
