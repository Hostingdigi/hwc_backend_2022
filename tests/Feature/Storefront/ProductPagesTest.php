<?php

use App\Mail\TemplateMail;
use App\Models\Customer;
use App\Support\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\ApiV2\ApiV2Fixtures;
use Tests\Support\Fixtures;

// Storefront ProductController: category, brand, promotion, search pages, their "Load More", and the
// product page's rating / enquiry / question forms. Tools (10) > Power Tools (11) > Drills (12).

uses(ApiV2Fixtures::class);

function ppgProduct(array $attrs = []): int
{
    $key = 'p-' . uniqid();

    return Fixtures::insert('products', $attrs + ['EnName' => 'Item ' . $key, 'UniqueKey' => $key, 'Price' => 10, 'StandardPrice' => 10,
        'Quantity' => 5, 'ProdStatus' => 1, 'Types' => 11, 'Brand' => 7]);
}

function ppgSql(callable $request): array
{
    DB::enableQueryLog();
    DB::flushQueryLog();
    $request();

    return collect(DB::getQueryLog())->pluck('query')->all();
}

beforeEach(function () {
    $this->seedStore();
    Fixtures::insert('static_pages', ['EnTitle' => 'Page not found', 'UniqueKey' => 'page-not-found', 'page_link' => 'page-not-found', 'ChContent' => 'Sorry', 'display_status' => 1]);
    Fixtures::insert('types', ['TypeId' => 12, 'EnName' => 'Drills', 'UniqueKey' => 'drills', 'ParentLevel' => 11, 'TypeStatus' => 1, 'DisplayOrder' => 1]);
    Fixtures::insert('types', ['TypeId' => 20, 'EnName' => 'Paint', 'UniqueKey' => 'paint', 'ParentLevel' => 0, 'TypeStatus' => 1, 'DisplayOrder' => 2]);
    Fixtures::insert('types', ['TypeId' => 21, 'EnName' => 'Old Stuff', 'UniqueKey' => 'old-stuff', 'ParentLevel' => 0, 'TypeStatus' => 0, 'DisplayOrder' => 3]);
    Fixtures::insert('brands', ['BrandId' => 8, 'EnName' => 'Makita', 'UniqueKey' => 'makita', 'BrandStatus' => 1]);
    Fixtures::insert('brands', ['BrandId' => 9, 'EnName' => '3M', 'UniqueKey' => '3m', 'BrandStatus' => 1]);
    Fixtures::insert('brands', ['BrandId' => 10, 'EnName' => 'Asian Paints', 'UniqueKey' => 'asian-paints', 'BrandStatus' => 0]);
});

// ---------------------------------------------------------------- listings

it('lists a category with only the offered sort and page size choices', function () {
    ppgProduct(['EnName' => 'Makita Drill', 'Brand' => 8]);
    ppgProduct(['EnName' => 'Hidden Drill', 'ProdStatus' => 0]);

    $this->get('/category/power-tools')->assertOk()->assertSee('Bosch Drill')->assertSee('Makita Drill')->assertDontSee('Hidden Drill');
    $this->get('/category/power-tools?bid=8')->assertOk()->assertSee('Makita Drill')->assertDontSee('Bosch Drill');

    $sql = implode("\n", ppgSql(fn () => $this->get('/category/power-tools?sortby=' . urlencode('Id; DROP TABLE products') . '&show=100000&bid=' . urlencode('8) OR (1=1'))->assertOk()));
    expect($sql)->not->toContain('DROP')->not->toContain('1=1')->toContain('order by `DisplayOrder` desc')->toContain('limit 20');
});

it('shows a brand, its products filtered by category, and not an inactive brand', function () {
    ppgProduct(['EnName' => 'Bosch Paint', 'Types' => 20]);

    $this->get('/brand/bosch')->assertOk()->assertSee('Bosch Drill')->assertSee('Bosch Paint');
    $this->get('/brand/bosch?cid=20')->assertOk()->assertSee('Bosch Paint')->assertDontSee('Bosch Drill');
    $this->get('/brand/asian-paints')->assertOk()->assertSee('Sorry');
});

it('lists promotions with their own category and brand filters', function () {
    ppgProduct(['EnName' => 'Promo Roller', 'Types' => 20, 'Brand' => 8, 'isPromotion' => 1]);

    $this->get('/promotions')->assertOk()->assertSee('Promo Roller')->assertDontSee('Bosch Drill')
        ->assertViewHas('categories', fn ($c) => $c->pluck('name')->all() === ['Paint'])
        ->assertViewHas('brands', fn ($b) => $b->pluck('name')->all() === ['Makita']);
});

it('searches name and code with the input bound and LIKE characters escaped', function () {
    ppgProduct(['EnName' => '50% Off Tape', 'ProdCode' => 'TP-9']);
    ppgProduct(['EnName' => '50 Rolls Tape']);

    $this->get('/search?searchkey=' . urlencode('50%'))->assertOk()->assertSee('50% Off Tape')->assertDontSee('50 Rolls Tape');
    $this->get('/search?searchkey=TP-9')->assertOk()->assertSee('50% Off Tape');
    $this->get('/search?searchkey=' . urlencode("x' OR '1'='1"))->assertOk()->assertDontSee('Bosch Drill');
    $this->get('/search?searchkey=')->assertRedirect('/');
});

it('loads more product cards for the same filters, with the same card as the page', function () {
    foreach (range(1, 21) as $i) {
        ppgProduct(['EnName' => sprintf('Drill Bit %02d', $i), 'DisplayOrder' => 100 - $i]);
    }
    $withOption = ppgProduct(['EnName' => 'Optioned Saw', 'DisplayOrder' => 1]);
    Fixtures::insert('product_options', ['Prod' => $withOption, 'Title' => 'Large', 'Price' => 1, 'Status' => 1]);

    $more = $this->post('/getproductslist', ['page' => 2, 'cid' => '11', 'sortby' => 'DisplayOrder', 'show' => 20])->assertOk()->getContent();
    expect($more)->toContain('Optioned Saw')->toContain('More Details')->not->toContain('Drill Bit 01')
        ->and(substr_count($more, 'class="tab-item"'))->toBe(3); // 23 products, 20 on page 1

    $search = $this->post('/getproductslist', ['page' => 1, 'searchkey' => 'Saw', 'cid' => '', 'bid' => ''])->assertOk()->getContent();
    expect(substr_count($search, 'class="tab-item"'))->toBe(1);
});

// ---------------------------------------------------------------- categories and brands

it('shows the category cards with product counts of their sub categories, in a fixed number of queries', function () {
    ppgProduct(['Types' => 12]);
    ppgProduct(['Types' => 12, 'ProdStatus' => 0]);
    ppgProduct(['Types' => 20]);

    $this->get('/types')->assertOk()
        ->assertViewHas('typeCounts', [10 => 2, 20 => 1]) // Bosch Drill (11) + one in Drills (12)
        ->assertSee(url('categories/tools'), false)->assertSee(url('category/paint'), false)->assertDontSee('Old Stuff');

    $few = count(ppgSql(fn () => $this->get('/types')));
    foreach (range(1, 5) as $i) {
        Fixtures::insert('types', ['EnName' => "Extra $i", 'UniqueKey' => "extra-$i", 'ParentLevel' => 0, 'TypeStatus' => 1, 'DisplayOrder' => 10 + $i]);
    }
    expect(count(ppgSql(fn () => $this->get('/types'))))->toBe($few);
});

it('loads more sub categories of the page category, not the top categories', function () {
    $html = $this->post('/gettypeslist', ['page' => 1, 'parent' => 10])->assertOk()->getContent();
    expect($html)->toContain('Power Tools')->not->toContain('Paint');

    $this->get('/categories/tools')->assertOk()->assertSee('Power Tools')->assertSee("'parent': '10'", false);
});

it('lists brands A-Z with one query, searched and by letter', function () {
    $queries = ppgSql(fn () => $this->get('/brands')->assertOk()->assertSee('Bosch')->assertSee('3M')->assertSee('Makita')->assertDontSee('Asian Paints'));
    expect(collect($queries)->filter(fn ($q) => str_contains($q, 'from `brands`'))->count())->toBeLessThanOrEqual(3);

    $this->get('/brands?filter=M')->assertSee('Makita')->assertDontSee('>Bosch<', false);
    $this->post('/brands', ['brandname' => 'bos'])->assertSee('Bosch')->assertDontSee('Makita');
});

// ---------------------------------------------------------------- product page

it('shows the product page breadcrumb from the top category down', function () {
    ppgProduct(['EnName' => 'Hammer Drill', 'UniqueKey' => 'hammer-drill', 'Types' => 12]);

    $this->get('/prod/hammer-drill')->assertOk()
        ->assertViewHas('category', 'Tools')->assertViewHas('subcategory', 'Power Tools')->assertViewHas('childcategory', 'Drills');
});

it('prices an option only when it belongs to the product', function () {
    $other = ppgProduct();
    $foreign = Fixtures::insert('product_options', ['Prod' => $other, 'Title' => 'X', 'Price' => 50, 'Status' => 1]);
    $own = Fixtures::insert('product_options', ['Prod' => $this->drill, 'Title' => '13mm', 'Price' => 5, 'Status' => 1]);

    expect($this->post('/setOptionPrice', ['prodid' => $this->drill, 'optionid' => $foreign, 'displayprice' => 54.50])->getContent())->toStartWith('54.50#')
        ->and($this->post('/setOptionPrice', ['prodid' => $this->drill, 'optionid' => $own, 'displayprice' => 54.50])->getContent())->toStartWith('59.50#');
});

it('saves a rating as the logged-in customer, not the customer id sent', function () {
    $this->post('/productrating', ['prodid' => $this->drill, 'rating' => 5, 'custid' => 1])->assertStatus(422);

    $customer = $this->makeCustomer();
    $this->actingAs($customer)->post('/productrating', ['prodid' => $this->drill, 'rating' => 4, 'comments' => 'Good', 'custid' => 999])->assertOk()->assertSee('Success');
    $this->actingAs($customer)->post('/productrating', ['prodid' => $this->drill, 'rating' => 5, 'comments' => 'Great'])->assertOk();
    $this->actingAs($customer)->post('/productrating', ['prodid' => $this->drill, 'rating' => 50])->assertStatus(422);

    expect(DB::table('product_reviews')->where('ProdId', $this->drill)->get(['CustomerId', 'rating', 'comments'])->map(fn ($r) => (array) $r)->all())
        ->toBe([['CustomerId' => $customer->cust_id, 'rating' => '5.00', 'comments' => 'Great']]);
});

it('emails a product enquiry with what the customer typed escaped', function () {
    Mail::fake();
    Fixtures::insert('emailtemplate', ['template_type' => 7, 'status' => 1, 'subject' => 'Enquiry {companyname}', 'content' => 'From {name}: {message} about {productdetails}']);

    $this->post('/enquiryemailus', ['name' => '<b>Tan</b>', 'email' => 'tan@example.test', 'phone' => '8123', 'message' => '<script>x</script>', 'productname' => 'Drill'])
        ->assertOk()->assertSee('Success');
    $this->post('/enquiryemailus', ['name' => 'Tan', 'email' => 'not-an-email', 'phone' => '8', 'message' => 'Hi'])->assertStatus(422);

    Mail::assertQueued(TemplateMail::class, 1);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => str_contains($mail->render(), '&lt;script&gt;') && !str_contains($mail->render(), '<script>x'));
});

it('refuses a product question without a name, email or question', function () {
    $this->post('/submitqa', ['name' => '', 'email' => 'x', 'question' => ''])->assertOk()->assertJson(['status' => false]);
    expect(DB::table('product_enquiries')->count())->toBe(0);

    $this->post('/submitqa', ['name' => 'Tan', 'email' => 'tan@example.test', 'question' => 'Battery?', 'productid' => $this->drill])
        ->assertOk()->assertJson(['status' => true]);
    expect(DB::table('product_enquiries')->value('product_id'))->toBe($this->drill);
});

// ---------------------------------------------------------------- images

it('serves an image from this server, else from the live site with USE_LIVE_MEDIA, else the fallback', function () {
    $dir = public_path('uploads/category');
    @mkdir($dir, 0777, true);
    file_put_contents($dir . '/ppg-test.png', 'x');

    try {
        config(['services.live_media.enabled' => false]);
        expect(Media::url('category', 'ppg-test.png'))->toBe(url('uploads/category/ppg-test.png'))
            ->and(Media::url('category', 'missing.png', 'none'))->toBe('none')
            ->and(Media::url('category', ''))->toBeNull()
            ->and(Media::url('category', '../../.env'))->toBeNull();

        config(['services.live_media.enabled' => true, 'services.live_media.url' => 'https://hardwarecity.com.sg/new']);
        expect(Media::url('category', 'ppg-test.png'))->toBe(url('uploads/category/ppg-test.png'))
            ->and(Media::url('brands', 'bosch logo.png'))->toBe('https://hardwarecity.com.sg/new/uploads/brands/bosch%20logo.png');

        // the category cards use it
        DB::table('types')->where('TypeId', 20)->update(['Image' => 'paint.jpg']);
        $this->get('/types')->assertSee('https://hardwarecity.com.sg/new/uploads/category/paint.jpg', false);
    } finally {
        @unlink($dir . '/ppg-test.png');
    }
});
