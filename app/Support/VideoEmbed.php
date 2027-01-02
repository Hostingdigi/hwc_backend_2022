<?php

namespace App\Support;

/**
 * YouTube embed codes (bannerads.Video, products.Video) shown as "click to play": the video's picture
 * and a play button. The YouTube player (a large download) loads only when the visitor clicks
 * (script in layouts/app.blade.php, styles .yt-facade in custom.css).
 */
class VideoEmbed
{
    /** Replaces each YouTube <iframe> of the embed code; anything else is returned unchanged. */
    public static function facade(?string $html): string
    {
        return preg_replace_callback('~<iframe\b[^>]*>\s*</iframe>~i', function (array $m): string {
            $iframe = $m[0];
            $src = self::attribute($iframe, 'src');
            // (?!videoseries): a playlist embed has no single video to show a picture of
            if (!preg_match('~^(?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/(?!videoseries)([A-Za-z0-9_-]{11})(?:\?|$)~i', $src, $id)) {
                return $iframe;
            }

            $title = self::attribute($iframe, 'title') ?: 'YouTube video';
            $play = $src . (str_contains($src, '?') ? '&' : '?') . 'autoplay=1';
            $width = (int) self::attribute($iframe, 'width');
            $height = (int) self::attribute($iframe, 'height');
            // the size of the embed code; inside .embed-responsive the container decides
            $style = $width > 0 && $height > 0 ? "--yt-width:{$width}px;--yt-ratio:{$width}/{$height}" : '';

            return '<div class="yt-facade embed-responsive-item" style="' . $style . '" data-src="' . e($play) . '" data-title="' . e($title) . '">'
                . '<img loading="lazy" src="https://i.ytimg.com/vi/' . $id[1] . '/hqdefault.jpg" alt="' . e($title) . '">'
                . '<button type="button" aria-label="' . e('Play video: ' . $title) . '"></button></div>';
        }, (string) $html) ?? (string) $html;
    }

    private static function attribute(string $tag, string $name): string
    {
        return preg_match('~\s' . $name . '\s*=\s*(["\'])(.*?)\1~is', $tag, $m) ? html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5) : '';
    }
}
