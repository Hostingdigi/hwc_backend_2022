<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Messages of the scrolling bar at the top of the site (and the app's offer messages): the active ones,
 * in display order, as plain text joined together.
 * status: 0 in-active, 1 active, 2 deleted (kept so a delete can be traced and undone).
 */
class Announcements extends Model
{
    protected $table = 'announcements';

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('status', '!=', self::DELETED);
    }

    /** Active messages in the order the site and the app show them */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE)->orderBy('display_order')->orderBy('id');
    }

    /** The message as the site shows it: plain text, spaces collapsed */
    public static function plainText(?string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
