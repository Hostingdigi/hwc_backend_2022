<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * USE_LIVE_MEDIA (staging / local with a database copied from live): a file under /uploads that is
 * not on this server is redirected to the same path on the live site (LIVE_MEDIA_URL). The web
 * server serves files that exist, so this only runs for missing ones.
 */
class LiveMediaController extends Controller
{
    public function __invoke(Request $request, string $path)
    {
        $base = (string) config('services.live_media.url');
        $segments = explode('/', str_replace('\\', '/', $path));

        // never to this same site (a loop), and only plain paths inside uploads
        abort_if(!config('services.live_media.enabled') || $base === '' || parse_url($base, PHP_URL_HOST) === $request->getHost(), 404);
        abort_if(in_array('..', $segments, true) || in_array('', $segments, true), 404);

        return redirect()->away($base . '/uploads/' . implode('/', array_map('rawurlencode', array_map('rawurldecode', $segments))), 302)
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
