<?php

namespace App\Support;

/**
 * width and height for an <img>, so the browser keeps room for the picture before it has loaded.
 * data-sized pairs them with "height: auto" in custom.css, so CSS widths keep the picture's own shape.
 */
class ImageSize
{
    /**
     * The attributes with the size of the file at $url when it is a file of this server. Otherwise
     * (staging / local showing the live site's pictures) the usual shape $width x $height, if given:
     * only give one for a picture whose width is set by CSS.
     */
    public static function attributes(?string $url, ?int $width = null, ?int $height = null): string
    {
        $size = self::read((string) $url);
        [$width, $height] = $size ?? [$width, $height];

        return $width && $height ? "width=\"{$width}\" height=\"{$height}\" data-sized" : '';
    }

    private static function read(string $url): ?array
    {
        foreach ([url('/'), (string) config('app.url')] as $site) {
            $site = rtrim($site, '/') . '/';
            if ($site !== '/' && str_starts_with($url, $site)) {
                $path = rawurldecode((string) strtok(substr($url, strlen($site)), '?'));
                if (str_contains($path, '..') || !is_file(public_path($path))) {
                    return null;
                }
                $size = @getimagesize(public_path($path));

                return $size && $size[0] > 0 && $size[1] > 0 ? [$size[0], $size[1]] : null;
            }
        }

        return null;
    }
}
