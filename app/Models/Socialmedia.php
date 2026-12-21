<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The social links of the site footer (socialmedia): a fixed list of networks, each with a link, an
 * on / off status and a display order. The footer picks the icon by id (ICONS).
 */
class Socialmedia extends Model
{
    protected $table = 'socialmedia';

    /** Footer icon per id: an image under public/images, or a Font Awesome class */
    public const ICONS = [
        1 => ['image' => 'fb.png'],
        2 => ['image' => 'insta.png'],
        3 => ['image' => 'linkedin.png'],
        4 => ['image' => 'youtube.png'],
        5 => ['class' => 'fa fa-pinterest'],
        6 => ['class' => 'fa fa-google-plus'],
    ];

    /** Active links with an address, in the order the footer shows them */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('status', 1)->where('sociallink', '!=', '')->whereNotNull('sociallink')
            ->orderBy('display_order')->orderBy('id');
    }
}
