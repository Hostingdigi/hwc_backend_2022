<?php

namespace App\Support;

/** Absolute URLs for files under public/uploads. */
class Media
{
    public static function upload(string $folder, ?string $file): ?string
    {
        return $file ? url('/uploads/' . $folder . '/' . rawurlencode($file)) : null;
    }

    /** Mobile image when there is one, otherwise the desktop image, otherwise a placeholder. */
    public static function productImage($product): string
    {
        $file = $product->MobileImage ?: $product->Image;

        return $file ? url('/uploads/product/' . rawurlencode($file)) : url('/images/noimage.png');
    }

    /**
     * The address of an uploaded file for a page: the file on this server; on staging / local with
     * USE_LIVE_MEDIA (a database copied from live) a file that is not here comes from the live site;
     * otherwise $fallback (null, or a placeholder such as Media::noImage()).
     */
    public static function url(string $folder, ?string $file, ?string $fallback = null): ?string
    {
        $file = trim((string) $file);
        if ($file === '' || str_contains($file, '..')) {
            return $fallback;
        }

        $path = 'uploads/' . trim($folder, '/') . '/' . rawurlencode($file);
        if (is_file(public_path('uploads/' . trim($folder, '/') . '/' . $file))) {
            return url($path);
        }

        $live = self::liveBase();

        return $live !== null ? $live . '/' . $path : $fallback;
    }

    /** Whether there is a file to show (on this server, or on the live site with USE_LIVE_MEDIA). */
    public static function exists(string $folder, ?string $file): bool
    {
        return self::url($folder, $file) !== null;
    }

    public static function noImage(): string
    {
        return url('/images/noimage.png');
    }

    /** LIVE_MEDIA_URL when USE_LIVE_MEDIA is on, else null. */
    private static function liveBase(): ?string
    {
        $base = (string) config('services.live_media.url');

        return config('services.live_media.enabled') && $base !== '' ? $base : null;
    }
}
