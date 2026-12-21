<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Shared by the banner tables (banner_master, promotions): ban_id, ban_name, ban_link, EnBanimage
 * (desktop), EnBanMobileimage (app / mobile), ban_caption, ban_status, display_order.
 * ban_status: 0 in-active, 1 active, 2 deleted (kept so a delete can be traced and undone).
 * The model defines FOLDER: its folder under public/uploads.
 */
trait IsBanner
{
    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public function initializeIsBanner(): void
    {
        $this->primaryKey = 'ban_id';
    }

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('ban_status', '!=', self::DELETED)->orWhereNull('ban_status'));
    }

    /** Active banners in the order the site and the app show them */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('ban_status', self::ACTIVE)->orderBy('display_order')->orderBy('ban_id');
    }

    public static function imageUrl(?string $file): string
    {
        return $file ? url('/uploads/' . static::FOLDER . '/' . $file) : '';
    }
}
