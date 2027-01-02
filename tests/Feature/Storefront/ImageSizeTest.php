<?php

use App\Support\ImageSize;

it('gives the real size of a picture of this server', function () {
    [$width, $height] = getimagesize(public_path('img/payments.webp'));

    expect(ImageSize::attributes(url('img/payments.webp'), 1, 1))->toBe("width=\"{$width}\" height=\"{$height}\" data-sized");
});

it('falls back to the usual shape, or to nothing, for a picture it cannot read', function () {
    expect(ImageSize::attributes('https://example.com/uploads/product/a.png', 660, 660))->toBe('width="660" height="660" data-sized')
        ->and(ImageSize::attributes('https://example.com/uploads/bannerads/a.jpg'))->toBe('')
        ->and(ImageSize::attributes(url('uploads/bannerads/missing.jpg')))->toBe('')
        ->and(ImageSize::attributes(url('../.env')))->toBe('')
        ->and(ImageSize::attributes(null))->toBe('');
});
