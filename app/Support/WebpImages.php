<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Smaller WebP copies of the uploaded images, in public/uploads/webp/{folder}/{file}.webp. The originals
 * are not touched. The copies are made by "php artisan images:webp" (scheduled, routes/console.php).
 */
class WebpImages
{
    /** Folders of public/uploads with pictures shown on the site, the home page ones first. */
    public const FOLDERS = ['promotionsbanner', 'bannermaster', 'bannerads', 'brands', 'pagecontent', 'category', 'product'];

    private const MAX_SIDE = 1920;
    /** Card pictures are shown at about 330px: twice that stays sharp on phone screens. */
    private const FOLDER_MAX_SIDE = ['product' => 660, 'brands' => 660, 'category' => 660];
    private const MAX_PIXELS = 16_000_000; // bigger ones could run out of memory
    private const QUALITY = 80;

    /**
     * The address of the WebP copy of uploads/{folder}/{file} when this server has an up to date one,
     * otherwise $url (the address of the original) unchanged.
     */
    public static function url(string $folder, ?string $file, ?string $url): ?string
    {
        $file = trim((string) $file);
        $base = Str::before((string) $url, '/uploads/');
        // an original served by another site (USE_LIVE_MEDIA) has no copy there that we know of
        if ($file === '' || str_contains($file, '..') || !str_contains((string) $url, '/uploads/') || !self::isThisSite($base)) {
            return $url;
        }

        $original = public_path("uploads/{$folder}/{$file}");
        $copy = self::copyPath($folder, $file);
        // an empty copy marks a picture that WebP would not make smaller
        if (!is_file($copy) || !is_file($original) || filesize($copy) === 0 || filemtime($copy) < filemtime($original)) {
            return $url;
        }

        return "{$base}/uploads/webp/{$folder}/" . rawurlencode($file) . '.webp';
    }

    public static function copyPath(string $folder, string $file): string
    {
        return public_path("uploads/webp/{$folder}/{$file}.webp");
    }

    /**
     * Makes the missing or outdated copies, at most $limit of them, of all FOLDERS or only $folder.
     * @return array{made: int, skipped: int}
     */
    public static function generate(int $limit, ?string $folder = null): array
    {
        $done = ['made' => 0, 'skipped' => 0];

        foreach ($folder ? array_intersect(self::FOLDERS, [$folder]) : self::FOLDERS as $folder) {
            $dir = public_path("uploads/{$folder}");
            if (!is_dir($dir)) {
                continue;
            }
            foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $entry) {
                if ($done['made'] + $done['skipped'] >= $limit) {
                    return $done;
                }
                if (!$entry->isFile() || !preg_match('/\.(jpe?g|png)$/i', $entry->getFilename())) {
                    continue;
                }
                $copy = self::copyPath($folder, $entry->getFilename());
                if (is_file($copy) && filemtime($copy) >= $entry->getMTime()) {
                    continue;
                }
                if (!is_dir(dirname($copy))) {
                    mkdir(dirname($copy), 0755, true);
                }
                if (self::convert($entry->getPathname(), $copy, self::FOLDER_MAX_SIDE[$folder] ?? self::MAX_SIDE)) {
                    $done['made']++;
                } else {
                    file_put_contents($copy, '');
                    $done['skipped']++;
                }
            }
        }

        return $done;
    }

    /**
     * Deletes the copies whose original is gone (deleted or renamed), of all FOLDERS or only $folder.
     * Only files inside public/uploads/webp are ever removed.
     */
    public static function prune(?string $folder = null): int
    {
        $removed = 0;

        foreach ($folder ? array_intersect(self::FOLDERS, [$folder]) : self::FOLDERS as $folder) {
            $dir = public_path("uploads/webp/{$folder}");
            if (!is_dir($dir)) {
                continue;
            }
            foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $entry) {
                $name = $entry->getFilename();
                if ($entry->isFile() && str_ends_with($name, '.webp') && !is_file(public_path("uploads/{$folder}/" . substr($name, 0, -5)))) {
                    $removed += (int) @unlink($entry->getPathname());
                }
            }
        }

        return $removed;
    }

    /** Writes the WebP copy; false when the picture cannot be read or the copy is not smaller. */
    private static function convert(string $source, string $target, int $maxSide): bool
    {
        $size = @getimagesize($source);
        if (!$size || $size[0] * $size[1] > self::MAX_PIXELS) {
            return false;
        }
        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (!$image) {
            return false;
        }

        imagepalettetotruecolor($image);
        // phone photos store their rotation beside the picture; the copy has to be turned itself
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($source)['Orientation'] ?? 1] ?? 0;
            $image = $angle ? imagerotate($image, $angle, 0) : $image;
        }

        $longest = max(imagesx($image), imagesy($image));
        if ($longest > $maxSide) {
            imagealphablending($image, false);
            $image = imagescale($image, (int) round(imagesx($image) * $maxSide / $longest), (int) round(imagesy($image) * $maxSide / $longest));
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        // written beside the target first, so a visitor never gets a half written file
        $temp = $target . '.tmp';
        $ok = imagewebp($image, $temp, self::QUALITY) && filesize($temp) > 0 && filesize($temp) < filesize($source);
        if ($ok) {
            return rename($temp, $target);
        }
        @unlink($temp);

        return false;
    }

    private static function isThisSite(string $base): bool
    {
        $host = fn (string $address) => strtolower((string) parse_url($address, PHP_URL_HOST));

        return $host($base) !== '' && in_array($host($base), [$host(url('/')), $host((string) config('app.url'))], true);
    }
}
