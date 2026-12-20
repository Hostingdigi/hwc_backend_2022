<?php

use App\Models\Admin;
use App\Models\Couponcode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Coupon codes (module 17): list, add, edit, delete, status toggle, customer search.

function couponAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function couponRow(array $overrides = [])
{
    return Fixtures::insert('coupon_code', $overrides + [
        'coupon_code' => 'SAVE10', 'validity' => now()->addMonth()->toDateString(), 'nooftimes' => 5,
        'discount_type' => 1, 'discount' => 10, 'customer_type' => 1, 'status' => 1,
    ]);
}

function couponForm(array $overrides = []): array
{
    return $overrides + [
        'coupon_code' => 'NEWYEAR', 'customer_id' => '0', 'category_id' => '0', 'brand_id' => '0',
        'validity' => now()->addMonth()->toDateString(), 'nooftimes' => '3', 'discount_type' => '1', 'discount' => '15',
        'customer_type' => '2', 'status' => '1',
    ];
}

beforeEach(function () {
    $this->actingAs(couponAdmin(), 'admin');
});

it('lists coupons with usage, restrictions and expiry', function () {
    $customer = Fixtures::insert('customer_master', ['cust_firstname' => 'Tan', 'cust_lastname' => 'Ah Kow', 'cust_email' => 'tan@example.test', 'cust_status' => 1]);
    $coupon = couponRow(['customer_id' => $customer]);
    couponRow(['coupon_code' => 'OLD', 'validity' => '2020-01-01', 'customer_type' => 3]);
    DB::table('coupon_code_usage')->insert(['coupon_id' => $coupon, 'customer_id' => $customer, 'order_id' => 1]);

    $this->get('/admin/couponcode')->assertOk()
        ->assertSee('SAVE10')->assertSee('1 / 5 per customer')->assertSee('tan@example.test')
        ->assertSee('Group Admin')->assertSee('Expired');
});

it('searches by code and filters by status', function () {
    couponRow();
    couponRow(['coupon_code' => 'XMAS', 'status' => 0]);

    $this->get('/admin/couponcode?search=xma')->assertOk()->assertSee('XMAS')->assertDontSee('SAVE10');
    $this->get('/admin/couponcode?status=1')->assertOk()->assertSee('SAVE10')->assertDontSee('XMAS');
});

it('shows the add form without listing every customer', function () {
    Fixtures::insert('customer_master', ['cust_email' => 'someone@example.test', 'cust_status' => 1]);
    $parent = Fixtures::insert('types', ['EnName' => 'Tools', 'ParentLevel' => 0]);
    $child = Fixtures::insert('types', ['EnName' => 'Drills', 'ParentLevel' => $parent]);
    Fixtures::insert('types', ['EnName' => 'Cordless', 'ParentLevel' => $child]);

    $this->get('/admin/couponcode/create')->assertOk()
        ->assertDontSee('someone@example.test')
        ->assertSeeInOrder(['Tools', '&gt; Drills', '&gt;&gt; Cordless'], false);
});

it('adds a coupon for everyone (no category used to crash: NULL in a NOT NULL column)', function () {
    $this->post('/admin/couponcode', couponForm(['coupon_code' => '  NEWYEAR ', 'category_id' => '']))
        ->assertRedirect('/admin/couponcode');

    $coupon = DB::table('coupon_code')->first();
    expect($coupon->coupon_code)->toBe('NEWYEAR')
        ->and((int) $coupon->category_id)->toBe(0)
        ->and((int) $coupon->customer_id)->toBe(0)
        ->and((float) $coupon->discount)->toBe(15.0);
});

it('refuses invalid coupons', function (array $overrides, string $field) {
    couponRow();

    $this->from('/admin/couponcode/create')->post('/admin/couponcode', couponForm($overrides))
        ->assertRedirect('/admin/couponcode/create')
        ->assertSessionHasErrors($field);

    expect(DB::table('coupon_code')->count())->toBe(1);
})->with([
    'duplicate code' => [['coupon_code' => 'save10'], 'coupon_code'],
    'no code' => [['coupon_code' => ''], 'coupon_code'],
    'percentage over 100' => [['discount_type' => '1', 'discount' => '150'], 'discount'],
    'zero discount' => [['discount' => '0'], 'discount'],
    'zero uses' => [['nooftimes' => '0'], 'nooftimes'],
    'bad date' => [['validity' => '31/12/2026'], 'validity'],
    'unknown customer' => [['customer_id' => '999999'], 'customer_id'],
    'unknown category' => [['category_id' => '999999'], 'category_id'],
    'unknown customer type' => [['customer_type' => '9'], 'customer_type'],
]);

it('allows a fixed discount over 100', function () {
    $this->post('/admin/couponcode', couponForm(['discount_type' => '2', 'discount' => '150']))->assertSessionHasNoErrors();

    expect((float) DB::table('coupon_code')->value('discount'))->toBe(150.0);
});

it('edits a coupon and keeps its own code allowed', function () {
    $coupon = couponRow();

    $this->get("/admin/couponcode/{$coupon}/edit")->assertOk()->assertSee('SAVE10');

    $this->put("/admin/couponcode/{$coupon}", couponForm(['coupon_code' => 'SAVE10', 'discount' => '20', 'status' => '0']))
        ->assertRedirect('/admin/couponcode');

    $row = DB::table('coupon_code')->find($coupon);
    expect((float) $row->discount)->toBe(20.0)->and((int) $row->status)->toBe(0);
});

it('shows the chosen customer on the edit form', function () {
    $customer = Fixtures::insert('customer_master', ['cust_firstname' => 'Tan', 'cust_email' => 'tan@example.test', 'cust_status' => 1]);
    $coupon = couponRow(['customer_id' => $customer]);

    $this->get("/admin/couponcode/{$coupon}/edit")->assertOk()
        ->assertSee('<option value="' . $customer . '" selected>', false)->assertSee('tan@example.test');
});

it('will not rename a coupon to another coupon\'s code', function () {
    $coupon = couponRow();
    couponRow(['coupon_code' => 'XMAS']);

    $this->put("/admin/couponcode/{$coupon}", couponForm(['coupon_code' => 'XMAS']))->assertSessionHasErrors('coupon_code');

    expect(DB::table('coupon_code')->where('id', $coupon)->value('coupon_code'))->toBe('SAVE10');
});

it('deletes a coupon by setting status 3, keeping the row for the orders that used it', function () {
    $coupon = couponRow();

    $this->post("/admin/couponcode/{$coupon}/destroy")->assertRedirect('/admin/couponcode');

    expect((int) DB::table('coupon_code')->where('id', $coupon)->value('status'))->toBe(3);
});

it('hides deleted coupons and treats them as not found', function () {
    $coupon = couponRow(['status' => 3]);
    couponRow(['coupon_code' => 'XMAS']);

    $this->get('/admin/couponcode')->assertOk()->assertSee('XMAS')->assertDontSee('SAVE10');

    $this->withoutExceptionHandling();
    expect(fn () => $this->get("/admin/couponcode/{$coupon}/edit"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('lets a deleted coupon\'s code be used again', function () {
    couponRow(['status' => 3]);

    $this->post('/admin/couponcode', couponForm(['coupon_code' => 'SAVE10']))->assertSessionHasNoErrors();

    expect(DB::table('coupon_code')->where('coupon_code', 'SAVE10')->pluck('status')->map(fn ($s) => (int) $s)->sort()->values()->all())->toBe([1, 3]);
});

it('shows expired coupons with an Expired badge and filters by them', function () {
    couponRow(['status' => 2, 'validity' => '2020-01-01']);
    couponRow(['coupon_code' => 'XMAS']);

    $this->get('/admin/couponcode?status=2')->assertOk()->assertSee('SAVE10')->assertDontSee('XMAS')->assertSee('badge badge-danger">Expired', false);
});

it('saves an active coupon whose date has already passed as expired', function () {
    $this->post('/admin/couponcode', couponForm(['validity' => now()->subDay()->toDateString(), 'status' => '1']))->assertSessionHasNoErrors();

    expect((int) DB::table('coupon_code')->value('status'))->toBe(2);
});

it('re-activates an expired coupon only after its date is moved on', function () {
    $coupon = couponRow(['status' => 2, 'validity' => '2020-01-01']);

    $this->post("/admin/couponcode/{$coupon}/2/updatestatus")->assertRedirect('/admin/couponcode')->assertSessionHas('error');
    expect((int) DB::table('coupon_code')->where('id', $coupon)->value('status'))->toBe(2);

    $this->put("/admin/couponcode/{$coupon}", couponForm(['coupon_code' => 'SAVE10', 'validity' => now()->addWeek()->toDateString(), 'status' => '1']))
        ->assertSessionHasNoErrors();
    expect((int) DB::table('coupon_code')->where('id', $coupon)->value('status'))->toBe(1);
});

it('toggles the stored status, whatever status the URL carries', function () {
    $coupon = couponRow(['status' => 1]);

    $this->post("/admin/couponcode/{$coupon}/0/updatestatus");
    expect((int) DB::table('coupon_code')->where('id', $coupon)->value('status'))->toBe(0);

    $this->post("/admin/couponcode/{$coupon}/0/updatestatus");
    expect((int) DB::table('coupon_code')->where('id', $coupon)->value('status'))->toBe(1);
});

it('gives "not found" for a coupon that does not exist', function ($method, $uri) {
    $this->withoutExceptionHandling();

    expect(fn () => $this->call($method, $uri, couponForm()))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
})->with([
    ['GET', '/admin/couponcode/999/edit'],
    ['PUT', '/admin/couponcode/999'],
    ['POST', '/admin/couponcode/999/destroy'],
    ['POST', '/admin/couponcode/999/1/updatestatus'],
]);

it('searches active customers for the customer box', function () {
    $tan = Fixtures::insert('customer_master', ['cust_firstname' => 'Tan', 'cust_lastname' => 'Ah Kow', 'cust_email' => 'tan@example.test', 'cust_status' => 1]);
    Fixtures::insert('customer_master', ['cust_firstname' => 'Tanya', 'cust_email' => 'tanya@example.test', 'cust_status' => 0]);

    $this->getJson('/admin/couponcode/customers?q=tan')->assertOk()
        ->assertExactJson(['results' => [['id' => $tan, 'text' => 'Tan Ah Kow - tan@example.test']]]);

    $this->getJson('/admin/couponcode/customers?q=t')->assertExactJson(['results' => []]);
});

it('checks the Add / Edit / Delete / Status rights on the server, not only in the list page', function () {
    $coupon = couponRow();
    $this->actingAs(couponAdmin('17'), 'admin');

    $this->get('/admin/couponcode')->assertOk();
    $this->get('/admin/couponcode/create')->assertForbidden();
    $this->post('/admin/couponcode', couponForm())->assertForbidden();
    $this->get("/admin/couponcode/{$coupon}/edit")->assertForbidden();
    $this->put("/admin/couponcode/{$coupon}", couponForm())->assertForbidden();
    $this->post("/admin/couponcode/{$coupon}/destroy")->assertForbidden();
    $this->post("/admin/couponcode/{$coupon}/1/updatestatus")->assertForbidden();
    $this->getJson('/admin/couponcode/customers?q=tan')->assertForbidden();

    expect(DB::table('coupon_code')->count())->toBe(1);
});

it('lets a role with the Edit right edit', function () {
    $coupon = couponRow();
    $this->actingAs(couponAdmin('17,17_Edit'), 'admin');

    $this->put("/admin/couponcode/{$coupon}", couponForm(['coupon_code' => 'SAVE10', 'discount' => '12']))->assertRedirect('/admin/couponcode');

    expect((float) DB::table('coupon_code')->where('id', $coupon)->value('discount'))->toBe(12.0);
});
