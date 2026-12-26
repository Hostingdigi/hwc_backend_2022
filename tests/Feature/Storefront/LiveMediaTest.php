<?php

use Tests\Support\Fixtures;

// USE_LIVE_MEDIA: on staging / local, an upload missing on this server is loaded from the live site.

beforeEach(function () {
    // the site's 404 page reads this page
    Fixtures::insert('static_pages', ['EnTitle' => 'Page not found', 'UniqueKey' => 'page-not-found', 'page_link' => 'page-not-found', 'ChContent' => 'Sorry', 'display_status' => 1]);
    config(['services.live_media.enabled' => true, 'services.live_media.url' => 'https://www.hardwarecity.com.sg']);
});

it('redirects a missing upload to the same path on the live site', function () {
    $this->get('/uploads/product/drill bit (1).jpg')
        ->assertRedirect('https://www.hardwarecity.com.sg/uploads/product/drill%20bit%20%281%29.jpg');
    $this->get('/uploads/brands/bosch.png')->assertRedirect('https://www.hardwarecity.com.sg/uploads/brands/bosch.png');
});

it('gives a 404 as before when USE_LIVE_MEDIA is off or no live address is set', function () {
    config(['services.live_media.enabled' => false]);
    $this->get('/uploads/product/a.jpg')->assertNotFound();

    config(['services.live_media.enabled' => true, 'services.live_media.url' => '']);
    $this->get('/uploads/product/a.jpg')->assertNotFound();
});

it('never redirects to itself or outside the uploads folder', function () {
    config(['services.live_media.url' => 'http://localhost']);
    $this->get('/uploads/product/a.jpg')->assertNotFound();

    config(['services.live_media.url' => 'https://www.hardwarecity.com.sg']);
    $this->get('/uploads/product/../../.env')->assertNotFound();
    $this->get('/uploads/product/%2e%2e/%2e%2e/.env')->assertNotFound();
});
