<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use HasFactory;

    /** Hidden brand ids per punchout client id, so the lookup runs once per request. */
    private static array $hiddenForPunchout = [];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'Brand', 'BrandId');
    }

    /**
     * Ids of the brands hidden from the current punchout client: brands whose
     * hide_puchout_clients (comma separated client ids) contains that client.
     * Empty when no punchout session is active.
     */
    public static function hiddenForPunchoutIds(): array
    {
        $clientId = self::punchoutClientId();
        if ($clientId <= 0) {
            return [];
        }

        return self::$hiddenForPunchout[$clientId] ??= self::query()
            ->whereNotNull('hide_puchout_clients')
            ->whereRaw("FIND_IN_SET(?, REPLACE(hide_puchout_clients, ' ', ''))", [$clientId])
            ->pluck('BrandId')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Per punchout client id: hidden brands that have no product allowed for the client. */
    private static array $listHiddenForPunchout = [];

    /**
     * Ids of the brands to leave out of brand lists for the current punchout client:
     * hidden brands (hiddenForPunchoutIds) with no active product that lists the
     * client in products.show_for_puchout_clients. A hidden brand that has such a
     * product stays listed, and its page shows only those products.
     */
    public static function listHiddenForPunchoutIds(): array
    {
        $hidden = self::hiddenForPunchoutIds();
        if (!$hidden) {
            return [];
        }

        $clientId = self::punchoutClientId();

        return self::$listHiddenForPunchout[$clientId] ??= array_values(array_diff($hidden, Product::query()
            ->whereIn('Brand', $hidden)
            ->where('ProdStatus', 1)
            ->whereRaw("FIND_IN_SET(?, REPLACE(IFNULL(show_for_puchout_clients, ''), ' ', '')) > 0", [$clientId])
            ->distinct()
            ->pluck('Brand')
            ->map(fn ($id) => (int) $id)
            ->all()));
    }

    /** The punchout client of the current session, or 0 when no punchout session is active. */
    public static function punchoutClientId(): int
    {
        return session('punchout') ? (int) session('punchout_client_id') : 0;
    }

    /** Leave out brands hidden from the current punchout client (see listHiddenForPunchoutIds). */
    public function scopeVisibleToPunchout(Builder $query): Builder
    {
        $hidden = self::listHiddenForPunchoutIds();

        return $hidden ? $query->whereNotIn($query->qualifyColumn('BrandId'), $hidden) : $query;
    }
}
