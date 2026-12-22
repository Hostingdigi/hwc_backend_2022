<?php

use App\Mail\TemplateMail;
use App\Models\Admin;
use App\Models\OrderMaster;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;

// Admin > Sales Order: paid orders (module 21), pending orders / quotations (35 live, 22 locally)
// and the archive of deleted orders (23).

function oadOrder(array $attrs = []): int
{
    return Fixtures::insert('order_master', $attrs + [
        'order_type' => 1, 'order_status' => 1, 'quotation_status' => 0, 'user_id' => 0, 'ship_method' => 2, 'delivery_times' => 1,
        'pay_method' => 'Paypal', 'order_from' => 0, 'payable_amount' => 100, 'discount_amount' => 0, 'shipping_cost' => 0,
        'packaging_fee' => 0, 'tax_collected' => 0, 'fuelcharges' => 0, 'handlingfee' => 0, 'order_updated_times' => 0, 'order_alt_text' => '',
        'bill_fname' => 'Tan', 'bill_lname' => 'Ah Kow', 'bill_email' => 'tan@example.test', 'bill_mobile' => '81234567',
        'ship_fname' => 'Tan', 'ship_lname' => 'Ah Kow', 'ship_email' => 'tan@example.test', 'ship_mobile' => '81234567',
        'ship_ads1' => '1 Test Road', 'ship_zip' => '123456', 'ship_country' => 'SG', 'bill_country' => 'SG',
        'date_entered' => '2026-12-10 10:00:00', 'created_at' => '2026-12-10 10:00:00',
    ]);
}

function oadLine(int $orderId, array $attrs = []): int
{
    return Fixtures::insert('order_details', $attrs + [
        'order_id' => $orderId, 'prod_id' => 501, 'prod_name' => 'Bosch Drill', 'prod_option' => '', 'prod_quantity' => 2, 'prod_unit_price' => 30,
    ]);
}

/** Logs in an admin with these role rights ('' = super admin). */
function oadLogin(string $rights = ''): void
{
    $priority = $rights === '' ? 0 : Fixtures::insert('role_rights', ['role_name' => 'Role ' . uniqid(), 'rights' => $rights]);
    test()->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'A', 'username' => 'a-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $priority,
    ])), 'admin');
}

function oadSql(callable $request): string
{
    DB::enableQueryLog();
    DB::flushQueryLog();
    $request();

    return collect(DB::getQueryLog())->pluck('query')->implode("\n");
}

function oadDeliveryPayload(int $orderId, array $overrides = []): array
{
    return $overrides + [
        'orderid' => $orderId, 'shipping_by' => 'DHL', 'requested_tracking_number' => 'DHL-1', 'ship_ads1' => '1 Test Road', 'ship_ads2' => '',
        'ship_country' => 189, 'ship_zip' => '123456', 'ship_mobile' => '81234567', 'order_status' => '2',
    ];
}

beforeEach(function () {
    // the site's 404 page reads this page
    Fixtures::insert('static_pages', ['EnTitle' => 'Page not found', 'UniqueKey' => 'page-not-found', 'page_link' => 'page-not-found', 'ChContent' => 'Sorry', 'display_status' => 1]);
    Fixtures::insert('settings', ['id' => 1, 'company_name' => 'HardwareCity', 'admin_email' => 'admin@example.test']);
    Fixtures::insert('country', ['countryid' => 189, 'countryname' => 'Singapore', 'countrycode' => 'SG', 'country_status' => 1]);
    Fixtures::insert('shipping_methods', ['Id' => 2, 'EnName' => 'Local Delivery', 'Status' => 1]);
    Fixtures::insert('shipping_methods', ['Id' => 3, 'EnName' => 'Self Collection at Store', 'Status' => 1]);
    Fixtures::insert('products', ['Id' => 501, 'EnName' => 'Bosch Drill', 'ProdCode' => 'GSB-550', 'Price' => 30, 'ProdStatus' => 1, 'Weight' => 1.5]);
    Fixtures::insert('products', ['Id' => 502, 'EnName' => 'Paint Roller', 'ProdCode' => 'PR-9', 'Price' => 5, 'ProdStatus' => 1, 'Weight' => 0.2]);
    $this->option = Fixtures::insert('product_options', ['Prod' => 501, 'Title' => '13mm', 'Price' => 2, 'Status' => 1, 'Weight' => 1.6]);
    $this->otherOption = Fixtures::insert('product_options', ['Prod' => 502, 'Title' => 'Large', 'Price' => 1, 'Status' => 1]);
    Fixtures::insert('emailtemplate', ['template_type' => 13, 'templatename' => 'Status', 'status' => 1, 'subject' => 'Order {orderid} {status}', 'content' => 'Hi {customername} {invoiceurl}']);
    Fixtures::insert('emailtemplate', ['template_type' => 12, 'templatename' => 'Collect', 'status' => 1, 'subject' => 'Collect {orderid}', 'content' => 'Remarks: {remarks}']);
    oadLogin();
});

// ---------------------------------------------------------------- lists

it('lists paid orders, not pending ones, with a fixed number of queries', function () {
    $paid = oadOrder();
    $pending = oadOrder(['order_status' => 0, 'bill_fname' => 'Pendingname']);

    $this->get('/admin/orders'); // first request: loads the admin's session data once
    $few = substr_count(oadSql(fn () => $this->get('/admin/orders')->assertOk()->assertSee('20261210' . str_pad($paid, 4, '0', STR_PAD_LEFT))->assertDontSee('Pendingname')), "\n");
    foreach (range(1, 5) as $i) {
        oadOrder(['ship_method' => 3]);
    }
    $many = substr_count(oadSql(fn () => $this->get('/admin/orders')->assertOk()->assertSee('Self Collection')), "\n");

    expect($many)->toBe($few);
});

it('binds the list filters and ignores values that are not a choice', function () {
    $sql = oadSql(fn () => $this->get('/admin/orders?filter_column=cust_firstname&filter_srch_type=2&filter_srch_val=' . urlencode('x" OR "1"="1')
        . '&order_status=' . urlencode('1 OR 1=1') . '&orderfrom=' . urlencode("2026-01-01' OR 1=1") . '&sort_column=' . urlencode('cust_password'))->assertOk());

    // the list query (the data warnings run their own order_status queries)
    $listSql = collect(explode("\n", $sql))->filter(fn ($q) => str_contains($q, '`bill_fname` like ?'))->implode("\n");
    expect($sql)->not->toContain('"1"="1')->not->toContain('OR 1=1')->not->toContain('cust_password');
    expect($listSql)->not->toBe('')->not->toContain('`order_status` = ?');
});

it('filters by status (shipped includes 3), dates, number range, name and source', function () {
    $shipped = oadOrder(['order_status' => 2, 'bill_fname' => 'Alpha']);
    $collected = oadOrder(['order_status' => 3, 'bill_fname' => 'Bravo']);
    $paid = oadOrder(['order_status' => 1, 'bill_fname' => 'Charlie', 'date_entered' => '2026-11-01 09:00:00', 'order_from' => 1]);

    $this->get('/admin/orders?order_status=2')->assertSee('Alpha')->assertSee('Bravo')->assertDontSee('Charlie');
    $this->get('/admin/orders?clear=1');
    $this->get('/admin/orders?orderfrom=2026-11-01&orderto=2026-11-01')->assertSee('Charlie')->assertDontSee('Alpha');
    $this->get("/admin/orders?clear=1");
    $this->get("/admin/orders?start_order_num={$collected}&end_order_num={$paid}")->assertSee('Bravo')->assertSee('Charlie')->assertDontSee('Alpha');
    $this->get('/admin/orders?clear=1');
    $this->get('/admin/orders?filter_column=cust_firstname&filter_srch_type=1&filter_srch_val=Bravo')->assertSee('Bravo')->assertDontSee('Alpha');
    $this->get('/admin/orders?clear=1');
    $this->get('/admin/orders?order_from=1')->assertSee('Charlie')->assertDontSee('Bravo');
});

it('remembers the filters until Clear', function () {
    oadOrder(['bill_fname' => 'Alpha']);
    oadOrder(['bill_fname' => 'Bravo']);

    $this->get('/admin/orders?filter_column=cust_firstname&filter_srch_type=1&filter_srch_val=Alpha')->assertSee('Alpha')->assertDontSee('Bravo');
    $this->get('/admin/orders')->assertSee('Alpha')->assertDontSee('Bravo'); // after working on an order
    $this->get('/admin/orders?clear=1')->assertSee('Alpha')->assertSee('Bravo');
});

it('lists only unpaid orders and quotations on the pending list', function () {
    oadOrder(['order_status' => 0, 'bill_fname' => 'Unpaid']);
    oadOrder(['order_status' => 0, 'order_type' => 2, 'bill_fname' => 'Quote']);
    oadOrder(['order_status' => 1, 'bill_fname' => 'Paidone']);

    $this->get('/admin/pendingorders')->assertOk()->assertSee('Unpaid')->assertSee('Quote')->assertSee('New')->assertDontSee('Paidone');
});

it('exports the filtered orders with their number, status and shipping method', function () {
    $id = oadOrder(['order_status' => 4, 'ship_method' => 3, 'bill_fname' => 'Alpha']);
    oadOrder(['bill_fname' => 'Bravo']);

    $csv = $this->get('/admin/exportorders?filter_column=cust_firstname&filter_srch_type=1&filter_srch_val=Alpha')->assertOk()->streamedContent();

    expect($csv)->toContain('20261210' . str_pad($id, 4, '0', STR_PAD_LEFT))->toContain('Delivered')->toContain('Self Collection')
        ->toContain('Alpha')->not->toContain('Bravo');
});

it('keeps the order id in the pending export number (it was only the date for ids of 4+ digits)', function () {
    $id = oadOrder(['order_id' => 12345, 'order_status' => 0]);

    expect($this->get('/admin/exportpendingorders')->assertOk()->streamedContent())->toContain('2026121012345');
});

// ---------------------------------------------------------------- rights

it('checks each action right on the server', function () {
    $id = oadOrder();
    oadLogin('21,21_View');

    $this->get('/admin/orders')->assertOk()->assertDontSee('chkdelete(' . $id . ')', false);
    $this->get("/admin/orders/{$id}")->assertOk()->assertDontSee('id="addNewItem"', false);
    $this->get('/admin/exportorders')->assertForbidden();
    $this->post("/admin/orders/{$id}/destroy")->assertForbidden();
    $this->post('/admin/orders/bulkaction', ['orderids' => [$id], 'bulk_action' => 'shipped'])->assertForbidden();
    $this->get("/admin/orders/{$id}/singledelivery")->assertForbidden();
    $this->postJson('/admin/update_order_item', ['order_id' => $id, 'action' => 'update_total', 'tot_price' => 1])->assertForbidden();

    expect(OrderMaster::where('order_id', $id)->value('order_status'))->toBe(1);
});

it('lets the pending orders role view and delete pending orders only', function () {
    $pending = oadOrder(['order_status' => 0]);
    $paid = oadOrder();
    oadLogin('35,35_View,35_Delete');

    $this->get("/admin/pendingorders/{$pending}")->assertOk();
    $this->get("/admin/pendingorders/{$paid}")->assertNotFound();
    $this->get("/admin/orders/{$paid}")->assertForbidden();
    $this->post("/admin/pendingorders/{$paid}/destroy")->assertNotFound();
    $this->post("/admin/pendingorders/{$pending}/destroy")->assertRedirect('/admin/pendingorders');

    expect(OrderMaster::where('order_id', $pending)->exists())->toBeFalse()
        ->and(DB::table('order_master_backup')->where('order_id', $pending)->exists())->toBeTrue();
});

// ---------------------------------------------------------------- delete = archive

it('moves a deleted order and its lines to the archive, where it can be opened', function () {
    $id = oadOrder(['bill_fname' => 'Archived']);
    oadLine($id);
    oadLine($id, ['prod_name' => 'Paint Roller']);

    $this->post("/admin/orders/{$id}/destroy")->assertRedirect('/admin/orders')->assertSessionHas('success');

    expect(OrderMaster::where('order_id', $id)->exists())->toBeFalse()
        ->and(DB::table('order_details')->where('order_id', $id)->count())->toBe(0)
        ->and(DB::table('order_master_backup')->where('order_id', $id)->value('bill_fname'))->toBe('Archived')
        ->and(DB::table('order_details_backup')->where('order_id', $id)->count())->toBe(2);

    $this->get('/admin/archives')->assertOk()->assertSee('Archived');
    oadLogin('23,23_View');
    $this->get("/admin/archiveorder/{$id}")->assertOk()->assertSee('Paint Roller');
});

it('does not accept a GET to delete an order', function () {
    $id = oadOrder();

    $this->get("/admin/orders/{$id}/destroy")->assertStatus(405);
    expect(OrderMaster::where('order_id', $id)->exists())->toBeTrue();
});

// ---------------------------------------------------------------- bulk actions

it('sets the status of the selected orders and emails the customers', function () {
    Mail::fake();
    $a = oadOrder();
    $b = oadOrder();
    $untouched = oadOrder();

    $this->post('/admin/orders/bulkaction', ['orderids' => [$a, $b], 'bulk_action' => 'shipped'])->assertRedirect('/admin/orders');

    expect(OrderMaster::whereIn('order_id', [$a, $b])->pluck('order_status')->all())->toBe([3, 3])
        ->and(OrderMaster::where('order_id', $untouched)->value('order_status'))->toBe(1);
    Mail::assertQueued(TemplateMail::class, 2);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => str_contains($mail->subjectLine, 'Shipped'));
});

it('does nothing for an unknown bulk action (it used to set the orders to unpaid)', function () {
    $id = oadOrder();

    $this->post('/admin/orders/bulkaction', ['orderids' => [$id], 'bulk_action' => 'converted'])->assertSessionHas('error');
    $this->post('/admin/orders/bulkaction', ['orderids' => [$id], 'bulk_action' => ''])->assertSessionHas('error');

    expect(OrderMaster::where('order_id', $id)->value('order_status'))->toBe(1);
});

it('marks pending quotations as converted, and only pending ones', function () {
    $quote = oadOrder(['order_status' => 0, 'order_type' => 2]);
    $paid = oadOrder(['order_type' => 2]);

    $this->post('/admin/pendingorders/pendingbulkaction', ['orderids' => [$quote, $paid], 'bulk_action' => 'converted'])->assertRedirect('/admin/pendingorders');

    expect(OrderMaster::where('order_id', $quote)->value('quotation_status'))->toBe(1)
        ->and(OrderMaster::where('order_id', $paid)->value('quotation_status'))->toBe(0);
});

// ---------------------------------------------------------------- deliveries

it('ships a single delivery order once, with every line', function () {
    Mail::fake();
    $id = oadOrder();
    oadLine($id);
    oadLine($id, ['prod_id' => 502, 'prod_quantity' => 5]);

    $this->get("/admin/orders/{$id}/singledelivery")->assertOk()->assertSee('1 Test Road');
    $this->post('/admin/orders/updatesingledelivery', oadDeliveryPayload($id))->assertRedirect('/admin/orders');

    expect(OrderMaster::where('order_id', $id)->first()->only(['order_status', 'ship_tracking_number']))->toBe(['order_status' => 2, 'ship_tracking_number' => 'DHL-1'])
        ->and(DB::table('order_delivery_details')->where('order_id', $id)->pluck('quantity')->sort()->values()->all())->toBe([2, 5]);
    Mail::assertQueued(TemplateMail::class, 1);

    // a second "shipped" does not record the order again
    $this->post('/admin/orders/updatesingledelivery', oadDeliveryPayload($id))->assertSessionHas('error');
    $this->get("/admin/orders/{$id}/singledelivery")->assertRedirect("/admin/orders/{$id}/deliverytrack");
    $this->get("/admin/orders/{$id}/deliverytrack")->assertOk()->assertSee('DHL-1');
    expect(DB::table('order_delivery_info')->where('order_id', $id)->count())->toBe(1);
});

it('validates the delivery form', function (array $override, string $field) {
    $id = oadOrder();

    $this->from("/admin/orders/{$id}/singledelivery")->post('/admin/orders/updatesingledelivery', oadDeliveryPayload($id, $override))->assertSessionHasErrors($field);
    expect(DB::table('order_delivery_info')->count())->toBe(0);
})->with([
    'unknown shipper' => [['shipping_by' => 'Pigeon'], 'shipping_by'],
    'no tracking number' => [['requested_tracking_number' => ''], 'requested_tracking_number'],
    'unknown country' => [['ship_country' => 999], 'ship_country'],
    'Ninja Van needs instructions' => [['shipping_by' => 'Ninja Van', 'delivery_instructions' => ''], 'delivery_instructions'],
    'unknown status' => [['order_status' => '7'], 'order_status'],
    'weight not a number' => [['weight' => 'heavy'], 'weight'],
]);

it('records part deliveries and refunds up to what is left of each line', function () {
    $id = oadOrder(['delivery_times' => 2]);
    $line = oadLine($id, ['prod_quantity' => 3]);
    $payload = fn ($qty, $action = 'delivery') => ['orderid' => $id, 'bulk_action' => $action, 'prodids' => [$line], 'detail_id_' . $line => $qty];

    $this->post('/admin/orders/updatemultipledelivery', $payload(2) + ['next_delivery_date' => '24 December, 2026'])->assertSessionHas('success');
    $this->post('/admin/orders/updatemultipledelivery', $payload(2, 'refund'))->assertSessionHasErrors('prodids'); // only 1 left
    $this->post('/admin/orders/updatemultipledelivery', $payload(1, 'refund'))->assertSessionHas('success');
    $this->post('/admin/orders/updatemultipledelivery', ['orderid' => $id, 'bulk_action' => 'delivery'])->assertSessionHasErrors('prodids');

    expect(OrderMaster::deliveryProgress($id))->toBe([$line => ['delivered' => 2, 'refunded' => 1]])
        ->and(DB::table('order_delivery_info')->where('order_id', $id)->orderBy('delivery_id')->value('next_delivery_date'))->toBe('2026-12-24');
    $this->get("/admin/orders/{$id}/multipledelivery")->assertOk()->assertSee('Bosch Drill: 2 Qty', false);
});

it('ignores lines of another order in a part delivery', function () {
    $id = oadOrder(['delivery_times' => 2]);
    oadLine($id);
    $foreign = oadLine(oadOrder());

    $this->post('/admin/orders/updatemultipledelivery', ['orderid' => $id, 'bulk_action' => 'delivery', 'prodids' => [$foreign], 'detail_id_' . $foreign => 1])
        ->assertSessionHasErrors('prodids');
    expect(DB::table('order_delivery_details')->count())->toBe(0);
});

it('edits the shipping details of one delivery of the order', function () {
    $id = oadOrder(['delivery_times' => 2]);
    $info = DB::table('order_delivery_info')->insertGetId(['order_id' => $id, 'status' => 1, 'order_status' => 1]);
    $otherInfo = DB::table('order_delivery_info')->insertGetId(['order_id' => oadOrder(), 'status' => 1, 'order_status' => 1]);

    $this->get("/admin/orders/{$id}/{$info}/deliveryinfo")->assertOk()->assertSee($id . str_pad($info, 4, '0', STR_PAD_LEFT));
    $this->get("/admin/orders/{$id}/{$otherInfo}/deliveryinfo")->assertNotFound();
    $this->post('/admin/orders/updatedeliveryinfo', oadDeliveryPayload($id, ['deliveryinfoid' => $info, 'requested_tracking_number' => 'DHL-9']))
        ->assertRedirect("/admin/orders/{$id}/multipledelivery");

    expect(DB::table('order_delivery_info')->where('delivery_id', $info)->value('ship_tracking_number'))->toBe('DHL-9');
});

it('saves a self collection and emails the escaped remarks', function () {
    Mail::fake();
    $id = oadOrder(['ship_method' => 3]);

    $this->get("/admin/orders/{$id}/selfcollect")->assertOk();
    $this->post('/admin/orders/updateselfcollect', ['orderid' => $id, 'order_status' => '9', 'colection_start_date' => '22 December, 2026',
        'colection_to_date' => '', 'remarks' => 'Counter 2 <b>'])->assertRedirect('/admin/orders');

    expect(OrderMaster::where('order_id', $id)->value('order_status'))->toBe(9)
        ->and(DB::table('self_collection_info')->where('order_id', $id)->first())
        ->colection_start_date->toBe('2026-12-22')->colection_to_date->toBeNull();
    Mail::assertQueued(TemplateMail::class, fn ($mail) => str_contains($mail->body, 'Counter 2 &lt;b&gt;'));

    $this->post('/admin/orders/updateselfcollect', ['orderid' => $id, 'order_status' => '5', 'remarks' => 'x'])->assertSessionHasErrors('order_status');
});

// ---------------------------------------------------------------- lines and totals

it('removes lines from the order total, keeps a history and the next letter, but not every line', function () {
    $id = oadOrder(['payable_amount' => 100]);
    $a = oadLine($id, ['prod_quantity' => 2, 'prod_unit_price' => 30]);
    $b = oadLine($id);

    $this->postJson('/admin/remove-order-items', ['order_id' => $id, 'items' => [$a, $b]])->assertJson(['status' => false, 'message' => "Can't remove all items."]);
    $this->postJson('/admin/remove-order-items', ['order_id' => $id, 'items' => [$a]])->assertJson(['status' => true]);

    expect(OrderMaster::where('order_id', $id)->first()->only(['payable_amount', 'order_alt_text', 'order_updated_times']))
        ->toBe(['payable_amount' => '40.00', 'order_alt_text' => 'A', 'order_updated_times' => 1])
        ->and(DB::table('order_update_history')->where('order_id', $id)->count())->toBe(1);
});

it('adds lines with the amount worked out on the server', function () {
    $id = oadOrder(['payable_amount' => 100]);
    oadLine($id);

    $this->postJson('/admin/add_more_items_to_order', ['order_id' => $id, 'total_amount' => 0.01, 'items' => [
        ['product_id' => 501, 'variant_id' => $this->option, 'quantity' => 2, 'unit_price' => 32],
        ['product_id' => 502, 'variant_id' => '', 'quantity' => 1, 'unit_price' => 5],
    ]])->assertJson(['status' => true]);

    expect(OrderMaster::where('order_id', $id)->value('payable_amount'))->toBe('169.00')
        ->and(DB::table('order_details')->where('order_id', $id)->where('prod_option', '13mm')->first())
        ->prod_code->toBe('GSB-550')->Weight->toBe('1.600');
});

it('refuses another product\'s option or a bad quantity when adding lines', function () {
    $id = oadOrder();

    $this->postJson('/admin/add_more_items_to_order', ['order_id' => $id, 'items' => [['product_id' => 501, 'variant_id' => $this->otherOption, 'quantity' => 1, 'unit_price' => 1]]])
        ->assertJson(['status' => false]);
    $this->postJson('/admin/add_more_items_to_order', ['order_id' => $id, 'items' => [['product_id' => 501, 'quantity' => 0, 'unit_price' => 1]]])
        ->assertJson(['status' => false]);

    expect(DB::table('order_details')->where('order_id', $id)->count())->toBe(0);
});

it('updates a line and the totals of the order', function () {
    $id = oadOrder();
    $line = oadLine($id);

    $this->postJson('/admin/update_order_item', ['order_id' => $id, 'action' => 'update_item', 'detail_id' => $line, 'quantity' => 3, 'price' => 28, 'variant_id' => $this->option])
        ->assertJson(['status' => true]);
    $this->postJson('/admin/update_order_item', ['order_id' => $id, 'action' => 'update_item', 'detail_id' => $line, 'quantity' => 3, 'price' => 28, 'variant_id' => $this->otherOption])
        ->assertJson(['status' => false]);
    $this->postJson('/admin/update_order_item', ['order_id' => $id, 'action' => 'update_total', 'tot_price' => 95.5, 'shipping' => 8, 'tax' => -1])
        ->assertJson(['status' => false]);
    $this->postJson('/admin/update_order_item', ['order_id' => $id, 'action' => 'update_total', 'tot_price' => 95.5, 'shipping' => 8, 'tax' => 7.89])
        ->assertJson(['status' => true]);

    expect(DB::table('order_details')->where('detail_id', $line)->first())->prod_quantity->toBe(3)->prod_option->toBe('13mm')
        ->and(OrderMaster::where('order_id', $id)->first()->only(['payable_amount', 'shipping_cost', 'tax_collected', 'order_alt_text']))
        ->toBe(['payable_amount' => '95.50', 'shipping_cost' => '8.00', 'tax_collected' => '7.89', 'order_alt_text' => 'B'])
        ->and(DB::table('order_update_history')->where('order_id', $id)->count())->toBe(2);
});

it('searches products by name or code for a new line, at most 50', function () {
    $this->getJson('/admin/search/prods?term=GSB')->assertJsonPath('results.0.text', 'Bosch Drill');
    $this->getJson('/admin/search/prods?term=' . urlencode('%'))->assertJsonCount(0, 'results');
    $this->postJson('/admin/fetch_otions_and_price', ['product_id' => 99999])->assertJson(['status' => false]);
    $this->postJson('/admin/fetch_otions_and_price', ['product_id' => 501])->assertJsonPath('data.variants.0.Title', '13mm');
});

it('opens the order pages and sends the old edit page to the order', function () {
    $id = oadOrder(['discount_id' => 0]);
    oadLine($id, ['prod_option' => '13mm']);

    $this->get("/admin/orders/{$id}")->assertOk()->assertSee('Bosch Drill')->assertSee('id="addNewItem"', false);
    $this->get("/admin/vieworders/{$id}")->assertOk()->assertSee('Paid, Shipping Pending');
    $this->get("/admin/orders/{$id}/edit")->assertRedirect("/admin/orders/{$id}");
    // an order without lines (the totals used the loop's last line)
    $this->get('/admin/orders/' . oadOrder())->assertOk();
});

it('shows Clear only while the list is searched or sorted', function () {
    $this->get('/admin/orders')->assertOk()->assertDontSee('?clear=1', false)->assertSee('CSV Export');
    $this->get('/admin/orders?filter_column=cust_email&filter_srch_type=1')->assertDontSee('?clear=1', false); // choices alone
    $this->get('/admin/orders?filter_srch_val=Tan')->assertSee('?clear=1', false);
    $this->get('/admin/orders?clear=1');
    $this->get('/admin/pendingorders?sort_column=3')->assertSee('pendingorders?clear=1', false);
});

// ---------------------------------------------------------------- data warnings

it('warns on the order list about overdue, empty and inactive-shipping orders', function () {
    Fixtures::insert('shipping_methods', ['Id' => 4, 'EnName' => 'Whampoa Outlet', 'Status' => 0]);
    $overdue = oadOrder(['date_entered' => now()->subDays(10)]);
    oadLine($overdue);
    $empty = oadOrder(['date_entered' => now()]);
    $closedOutlet = oadOrder(['date_entered' => now(), 'ship_method' => 4]);
    oadLine($closedOutlet);
    oadLine(oadOrder(['date_entered' => now(), 'order_status' => 4, 'ship_method' => 4])); // delivered: not warned

    $this->get('/admin/orders')->assertOk()
        ->assertSee('1 paid order waiting for shipping for more than 7 days')
        ->assertSee('order_status=1&amp;sort_column=1', false)
        ->assertSee('Paid order with no items: order id ' . $empty)
        ->assertSee('Whampoa Outlet (1)');
});

it('shows no data warnings on the order list when the open orders are fine', function () {
    oadLine(oadOrder(['date_entered' => now()]));

    $this->get('/admin/orders')->assertOk()
        ->assertDontSee('waiting for shipping')->assertDontSee('with no items')->assertDontSee('no longer active');
});

it('warns on the pending list about expired quotations and inactive shipping methods', function () {
    Fixtures::insert('paymentsettings', ['quotation_expiry_day' => 30]);
    Fixtures::insert('shipping_methods', ['Id' => 4, 'EnName' => 'Whampoa Outlet', 'Status' => 0]);
    oadOrder(['order_type' => 2, 'order_status' => 0, 'created_at' => now()->subDays(40)]);
    oadOrder(['order_type' => 2, 'order_status' => 0, 'created_at' => now()->subDays(5), 'ship_method' => 4]);
    oadOrder(['order_type' => 2, 'order_status' => 0, 'quotation_status' => 1, 'created_at' => now()->subDays(40)]); // converted

    $this->get('/admin/pendingorders')->assertOk()
        ->assertSee('1 unpaid quotation past its validity')
        ->assertSee('Unpaid orders and quotations use a shipping method that is no longer active: Whampoa Outlet (1)');
});

it('warns on the order page about inactive products, retired options and totals that do not add up', function () {
    Fixtures::insert('products', ['Id' => 503, 'EnName' => 'Old Saw', 'ProdCode' => 'OS-1', 'Price' => 9, 'ProdStatus' => 0]);
    $id = oadOrder(['payable_amount' => 100]);
    oadLine($id, ['prod_id' => 503, 'prod_name' => 'Old Saw', 'prod_quantity' => 1, 'prod_unit_price' => 9]);
    oadLine($id, ['prod_option' => '20mm']); // 501 has only the 13mm option
    oadLine($id, ['prod_option' => '13mm']);

    $this->get("/admin/orders/{$id}")->assertOk()
        ->assertSee('&quot;Old Saw&quot; is inactive in Products', false)
        ->assertSee('The option &quot;20mm&quot; of &quot;Bosch Drill&quot; is no longer an active option', false)
        ->assertDontSee('The option &quot;13mm&quot;', false)
        ->assertSee('The items add up to S$129.00, but Sub Total + GST is S$100.00');
});

it('shows no data warnings on a sound order page, and none on product state once the order is delivered', function () {
    $id = oadOrder(['payable_amount' => 60]);
    oadLine($id);
    $this->get("/admin/orders/{$id}")->assertOk()->assertDontSee('alert-warning')->assertDontSee('alert-info')->assertDontSee('alert-danger');

    Fixtures::insert('products', ['Id' => 503, 'EnName' => 'Old Saw', 'ProdCode' => 'OS-1', 'Price' => 9, 'ProdStatus' => 2]);
    $delivered = oadOrder(['payable_amount' => 9, 'order_status' => 4]);
    oadLine($delivered, ['prod_id' => 503, 'prod_name' => 'Old Saw', 'prod_quantity' => 1, 'prod_unit_price' => 9]);
    $this->get("/admin/orders/{$delivered}")->assertOk()->assertDontSee('in Products');
});

it('has a Back button to the list the order page belongs to', function () {
    $paid = oadOrder();
    $pending = oadOrder(['order_status' => 0]);

    $back = fn (string $url) => '<a href="' . url($url) . '"';
    $this->get("/admin/orders/{$paid}")->assertOk()->assertSee($back('admin/orders'), false)->assertSee('>Back</a>', false);
    $this->get("/admin/vieworders/{$paid}")->assertOk()->assertSee($back('admin/orders'), false);
    $this->get("/admin/pendingorders/{$pending}")->assertOk()->assertSee($back('admin/pendingorders'), false);
});

// ---------------------------------------------------------------- archives

/** An archived order straight in the backup tables. */
function oadArchived(array $attrs = [], int $lines = 1): int
{
    $id = oadOrder($attrs);
    $row = (array) DB::table('order_master')->where('order_id', $id)->first();
    DB::table('order_master')->where('order_id', $id)->delete();
    DB::table('order_master_backup')->insert($row);
    foreach (range(1, $lines) as $i) {
        $line = (array) DB::table('order_details')->where('detail_id', oadLine($id))->first();
        DB::table('order_details')->where('detail_id', $line['detail_id'])->delete();
        DB::table('order_details_backup')->insert($line);
    }

    return $id;
}

it('records when and by whom an order was deleted and shows it on the Archives', function () {
    $admin = Fixtures::insert('admins', ['name' => 'Priya', 'username' => 'p-' . uniqid(), 'designation' => '', 'password' => 'x', 'priority' => 0]);
    $this->actingAs(\App\Models\Admin::find($admin), 'admin');
    $id = oadOrder(['bill_fname' => 'Gone']);
    oadLine($id);

    $this->post("/admin/orders/{$id}/destroy")->assertRedirect('/admin/orders');

    $row = DB::table('order_master_backup')->where('order_id', $id)->first();
    expect((int) $row->archived_by)->toBe($admin)->and($row->archived_at)->not->toBeNull();
    $this->get('/admin/archives')->assertOk()->assertSee('Gone')->assertSee('by Priya')->assertSee('Paid, Shipping Pending');
    $this->get("/admin/archiveorder/{$id}")->assertOk()->assertSee('This order was deleted on')->assertSee('by Priya')
        ->assertSee('<a href="' . url('admin/archives') . '"', false)
        ->assertDontSee('fa-pencil');
});

it('filters the Archives, binds the values and pages without per-row queries', function () {
    oadArchived(['bill_fname' => 'Alpha', 'order_status' => 0]);
    oadArchived(['bill_fname' => 'Bravo', 'order_status' => 4]);

    $this->get('/admin/archives?order_status=0')->assertOk()->assertSee('Alpha')->assertDontSee('Bravo')->assertSee('?clear=1', false);
    $this->get('/admin/archives?clear=1')->assertSee('Bravo')->assertDontSee('?clear=1', false);
    $this->get('/admin/archives?filter_column=cust_firstname&filter_srch_val=' . urlencode("Br%' OR 1=1"))->assertOk()->assertDontSee('Bravo');
    $this->get('/admin/archives?clear=1');

    $few = substr_count(oadSql(fn () => $this->get('/admin/archives')->assertOk()), "\n");
    foreach (range(1, 4) as $i) {
        oadArchived();
    }
    expect(substr_count(oadSql(fn () => $this->get('/admin/archives')->assertOk()), "\n"))->toBe($few);
});

it('warns about archived orders without items and orders that were not fully deleted', function () {
    oadArchived([], 1);
    $noItems = oadArchived(['bill_fname' => 'Empty'], 1);
    DB::table('order_details_backup')->where('order_id', $noItems)->delete();
    $half = oadOrder();
    DB::table('order_master_backup')->insert((array) DB::table('order_master')->where('order_id', $half)->first());

    $this->get('/admin/archives')->assertOk()
        ->assertSee('Also still in the orders (not fully deleted): order id ' . $half)
        ->assertSee('2 deleted orders without archived items'); // the half-deleted one has none either
});

it('keeps the Archives to admins with the archive right', function () {
    $id = oadArchived();
    oadLogin('21,21_View');
    $this->get('/admin/archives')->assertForbidden();
    $this->get("/admin/archiveorder/{$id}")->assertForbidden();

    oadLogin('23,23_View');
    $this->get('/admin/archives')->assertOk()->assertSee('/admin/archiveorder/' . $id, false);
    $this->get('/admin/archiveorder/999999')->assertNotFound();
});
