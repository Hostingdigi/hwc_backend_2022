<?php

use App\Support\VideoEmbed;
use Tests\Feature\ApiV2\ApiV2Fixtures;
use Tests\Support\Fixtures;

// Speed: YouTube players load on click, and the chat loads after the visitor's first action.

uses(ApiV2Fixtures::class);

const YT_EMBED = '<iframe width="732" height="412" src="https://www.youtube.com/embed/ZRUZL69MiEI?si=abc" title="YouTube video player" frameborder="0" allowfullscreen></iframe>';

it('shows a YouTube embed as a picture with a play button', function () {
    expect(VideoEmbed::facade(YT_EMBED))->not->toContain('<iframe')
        ->toContain('https://i.ytimg.com/vi/ZRUZL69MiEI/hqdefault.jpg')
        ->toContain('data-src="https://www.youtube.com/embed/ZRUZL69MiEI?si=abc&amp;autoplay=1"')
        ->toContain('--yt-width:732px;--yt-ratio:732/412');
});

it('leaves other embed codes as they are', function (string $code) {
    expect(VideoEmbed::facade($code))->toBe($code);
})->with([
    'another site' => '<iframe src="https://player.vimeo.com/video/76979871"></iframe>',
    'a playlist' => '<iframe src="https://www.youtube.com/embed/videoseries?list=PL123"></iframe>',
    'a look-alike host' => '<iframe src="https://youtube.com.example.com/embed/ZRUZL69MiEI"></iframe>',
    'plain text' => 'no video',
]);

it('loads no video player or chat with the home page, and tracks the Analytics 4 property', function () {
    $this->seedStore();
    Fixtures::insert('banner_ads', ['ban_name' => 'Video Ad', 'PageId' => 'home', 'Video' => YT_EMBED, 'ban_status' => 1, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->app['env'] = 'production';

    $this->get('/')->assertOk()->assertSee('yt-facade', false)->assertDontSee('<iframe width="732"', false)
        ->assertSee("window.addEventListener(name, loadChat", false)
        ->assertSee("gtag('config', 'G-03LMD50BHH')", false)->assertDontSee('UA-142468295-1');
});
