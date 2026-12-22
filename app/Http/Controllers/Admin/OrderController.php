<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TemplateMail;
use App\Models\Country;
use App\Models\Couponcode;
use App\Models\EmailTemplate;
use App\Models\Order;
use App\Models\OrderDeliveryDetails;
use App\Models\OrderDeliveryInfo;
use App\Models\OrderDetails;
use App\Models\OrderDetailsBackup;
use App\Models\OrderMaster;
use App\Models\OrderMasterBackup;
use App\Models\OrderUpdateHistory;
use App\Models\PaymentMethods;
use App\Models\Product;
use App\Models\ProductOptions;
use App\Models\SelfCollectionInfo;
use App\Models\Settings;
use App\Models\ShippingMethods;
use App\Models\SMS;
use App\Services\OrderServices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Admin > Sales Order: paid orders (module 21), pending orders / quotations (module 35 on live,
 * 22 locally) and the archive of deleted orders (module 23). AuthorizeAdminModule checks access
 * to the module; each action's right (View, Edit, Delete, Bulk Action, Export CSV) is checked here.
 *
 * Delete moves the order and its lines to order_master_backup / order_details_backup (the
 * Archives page) and is logged. Every change to an order's lines or totals first saves the
 * order as it was in order_update_history and gives the order number a new letter (A, B, ...).
 *
 * The list filters are remembered in the session (per list), so the list comes back as it was
 * after working on an order; Clear forgets them.
 */
class OrderController extends Controller
{
    private const ORDERS = [21];
    /** Pending orders / quotations: 35 in the live role rights, 22 locally. */
    private const PENDING = [22, 35];
    private const ARCHIVE = [23];
    private const PER_PAGE = 100;

    private const FILTERS = ['order_status', 'order_type', 'orderfrom', 'orderto', 'start_order_num', 'end_order_num',
        'filter_column', 'filter_srch_type', 'filter_srch_val', 'sort_column', 'pay_method', 'order_from'];

    /** filter_column => billing column searched */
    private const SEARCH_COLUMNS = ['cust_firstname' => 'bill_fname', 'cust_lastname' => 'bill_lname', 'cust_email' => 'bill_email', 'cust_phone' => 'bill_mobile'];

    /** sort_column => [column, direction]; anything else: newest first. */
    private const SORTS = [
        '1' => ['date_entered', 'asc'], '2' => ['date_entered', 'desc'],
        '3' => ['bill_fname', 'asc'], '4' => ['bill_fname', 'desc'],
        '5' => ['bill_lname', 'asc'], '6' => ['bill_lname', 'desc'],
    ];

    /** Status filter of the order list (2 also finds 3: both are "Shipped"). */
    public const LIST_STATUSES = ['1' => 'Paid, Shipment Pending', '2' => 'Shipped', '4' => 'Delivered', '5' => 'On The Way To You',
        '6' => 'Partially Delivered', '7' => 'Partially Refunded', '8' => 'Fully Refunded', '9' => 'Ready For Collection'];
    /** Status filter of the Archives (unpaid orders are deleted too). */
    public const ARCHIVE_STATUSES = ['0' => 'Payment Pending'] + self::LIST_STATUSES;
    private const ARCHIVE_LIST_COLUMNS = ['order_id', 'order_type', 'order_status', 'quotation_status', 'ship_method', 'delivery_times',
        'pay_method', 'payable_amount', 'bill_fname', 'bill_lname', 'bill_email', 'date_entered', 'created_at'];

    /** bulk action => [order_status, status text for the email / SMS] */
    private const BULK_STATUS = [
        'on_the_way' => [5, 'On The Way'],
        'partial_delivered' => [6, 'Partially Delivered'],
        'partial_refunded' => [7, 'Partially Refunded'],
        'full_refunded' => [8, 'Fully Refunded'],
        'shipped' => [3, 'Shipped'],
    ];
    private const BULK_DELIVERY = ['single_delivery' => 1, 'multiple_delivery' => 2];

    public const SHIPPERS = ['Ninja Van', 'HWC Own Feet', 'DHL'];
    public const NINJA_BOXES = ['S', 'M', 'L'];

    private const EMAIL_SELF_COLLECTION = 12;
    private const EMAIL_STATUS = 13;

    // ---------------------------------------------------------------- lists

    public function index(Request $request)
    {
        $filters = $this->rememberFilters($request, 'orderFilters');

        return $this->listView('admin.order.index', $this->filteredOrders($filters, false), $filters, self::ORDERS, $this->orderListWarnings());
    }

    public function pendingorders(Request $request)
    {
        $filters = $this->rememberFilters($request, 'pendingOrderFilters');

        return $this->listView('admin.order.pendingorders', $this->filteredOrders($filters, true), $filters, self::PENDING, $this->pendingListWarnings());
    }

    public function exportorders(Request $request)
    {
        $this->authorizeAction(self::ORDERS, 'Export CSV');

        return $this->exportCsv($this->filteredOrders($this->queryFilters($request), false));
    }

    public function exportpendingorders(Request $request)
    {
        $this->authorizeAction(self::PENDING, 'Export CSV');

        return $this->exportCsv($this->filteredOrders($this->queryFilters($request), true));
    }

    /** Archives: the deleted orders (order_master_backup), with the order list's filters. */
    public function deletedorders(Request $request)
    {
        $this->authorizeAction(self::ARCHIVE, 'View');

        $filters = $this->rememberFilters($request, 'archiveFilters');
        if (!$this->hasArchiveTables()) {
            return view('admin.order.deletedorders', [
                'orders' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, self::PER_PAGE),
                'filters' => $filters, 'payMethods' => collect(), 'selfCollection' => [], 'adminNames' => [], 'canView' => false,
                'warnings' => [['danger', 'The archive tables (order_master_backup, order_details_backup) are missing: deleted orders cannot be kept. Run the database migrations.']],
            ]);
        }

        $query = $this->applyFilters(OrderMasterBackup::query(), $filters, self::ARCHIVE_STATUSES);
        if (in_array($filters['sort_column'], ['', '0'], true) && $this->hasArchiveColumns()) {
            $query->reorder()->orderByDesc('archived_at')->orderByDesc('order_id'); // newest deleted first
        }
        $orders = $query->select(self::ARCHIVE_LIST_COLUMNS)->addSelect($this->hasArchiveColumns() ? ['archived_at', 'archived_by'] : [])
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.order.deletedorders', [
            'orders' => $orders,
            'filters' => $filters,
            'payMethods' => OrderMasterBackup::where('pay_method', '!=', '')->distinct()->orderBy('pay_method')->pluck('pay_method'),
            'selfCollection' => $this->selfCollectionMethods(),
            'adminNames' => $this->adminNames($orders->pluck('archived_by')),
            'canView' => $this->can(self::ARCHIVE, 'View'),
            'warnings' => $this->archiveWarnings(),
        ]);
    }

    /** A deleted order, read-only, on the same page as an order. */
    public function archiveorder($orderid)
    {
        $this->authorizeAction(self::ARCHIVE, 'View');
        abort_unless($this->hasArchiveTables(), 404);

        return $this->orderPage('admin.order.orderview', OrderMasterBackup::where('order_id', (int) $orderid)->firstOrFail(), false, 'admin/archives', true);
    }

    // ---------------------------------------------------------------- one order

    public function show($id)
    {
        $this->authorizeAction(self::ORDERS, 'View');

        return $this->orderPage('admin.order.orderdetails', $this->find($id), $this->can(self::ORDERS, 'Edit'));
    }

    public function vieworder($id)
    {
        $this->authorizeAction(self::ORDERS, 'View');

        return $this->orderPage('admin.order.orderview', $this->find($id), false);
    }

    /** A pending order / quotation, for whoever works on the pending list. */
    public function pendingshow($id)
    {
        $this->authorizeAction(self::PENDING, 'View');

        return $this->orderPage('admin.order.orderview', $this->findPending($id), false, 'admin/pendingorders');
    }

    /** There is no separate edit page: lines and totals are edited on the order page. */
    public function edit($id)
    {
        return redirect('/admin/orders/' . (int) $id);
    }

    public function destroy($id)
    {
        $this->authorizeAction(self::ORDERS, 'Delete');

        $order = $this->find($id);
        $this->archive($order);

        return redirect('/admin/orders')->with('success', 'Order Successfully Deleted!');
    }

    public function pendingdestroy($id)
    {
        $this->authorizeAction(self::PENDING, 'Delete');

        $order = $this->findPending($id);
        $this->archive($order);

        return redirect('/admin/pendingorders')->with('success', 'Order Successfully Deleted!');
    }

    // ---------------------------------------------------------------- bulk actions

    public function bulkaction(Request $request)
    {
        $this->authorizeAction(self::ORDERS, 'Bulk Action');

        $action = (string) $request->input('bulk_action');
        if (!isset(self::BULK_STATUS[$action]) && !isset(self::BULK_DELIVERY[$action])) {
            return redirect('/admin/orders')->with('error', 'Please choose an action.');
        }

        $orders = OrderMaster::whereIn('order_id', $this->ids($request))->get();
        if ($orders->isEmpty()) {
            return redirect('/admin/orders')->with('error', 'Please select the orders.');
        }

        if (isset(self::BULK_DELIVERY[$action])) {
            OrderMaster::whereIn('order_id', $orders->pluck('order_id'))->update(['delivery_times' => self::BULK_DELIVERY[$action]]);
        } else {
            [$status, $statusText] = self::BULK_STATUS[$action];

            foreach ($orders as $order) {
                $wasRefunded = (int) $order->order_status === 8;
                OrderMaster::where('order_id', $order->order_id)->update(['order_status' => $status]);

                // Atome is refunded through its API, once: not again when the order already was fully refunded
                if ($action === 'full_refunded' && !$wasRefunded && $order->pay_method === 'Atome') {
                    $this->refundAtome($order);
                }

                $this->sendStatusEmail($order, $statusText);
                $this->sendStatusSms($order, $statusText);
            }
        }

        $this->log('Orders bulk update', ['action' => $action, 'ids' => $orders->pluck('order_id')->all()]);

        return redirect('/admin/orders')->with('success', 'Order Status Successfully Updated!');
    }

    public function pendingbulkaction(Request $request)
    {
        $this->authorizeAction(self::PENDING, 'Bulk Action');

        $action = (string) $request->input('bulk_action');
        if (!isset(self::BULK_STATUS[$action]) && !isset(self::BULK_DELIVERY[$action]) && $action !== 'converted') {
            return redirect('/admin/pendingorders')->with('error', 'Please choose an action.');
        }

        $ids = $this->pendingQuery()->whereIn('order_id', $this->ids($request))->pluck('order_id')->all();
        if (!$ids) {
            return redirect('/admin/pendingorders')->with('error', 'Please select the orders.');
        }

        $set = match (true) {
            $action === 'converted' => ['quotation_status' => 1],
            isset(self::BULK_DELIVERY[$action]) => ['delivery_times' => self::BULK_DELIVERY[$action]],
            default => ['order_status' => self::BULK_STATUS[$action][0]],
        };
        OrderMaster::whereIn('order_id', $ids)->update($set);

        $this->log('Pending orders bulk update', ['action' => $action, 'ids' => $ids]);

        return redirect('/admin/pendingorders')->with('success', 'Order Status Successfully Updated!');
    }

    // ---------------------------------------------------------------- self collection

    public function selfcollect($id)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($id);

        return view('admin.order.selfcollect', ['order' => $order, 'orderNumber' => $order->displayNumber()]);
    }

    public function updateselfcollect(Request $request)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($request->input('orderid'));
        $data = $request->validate([
            'order_status' => ['required', Rule::in(['1', '9', '3'])],
            'colection_start_date' => ['nullable', 'string', 'max:50'],
            'colection_start_time' => ['nullable', 'string', 'max:50'],
            'colection_to_date' => ['nullable', 'string', 'max:50'],
            'colection_to_time' => ['nullable', 'string', 'max:50'],
            'remarks' => ['required', 'string', 'max:2000'],
        ]);

        $from = $this->parseDate($data['colection_start_date'] ?? null);
        $to = $this->parseDate($data['colection_to_date'] ?? null);
        if ($from === false || $to === false) {
            return back()->withInput()->withErrors(['colection_start_date' => 'Please enter valid collection dates.']);
        }

        (new SelfCollectionInfo())->forceFill([
            'order_id' => $order->order_id,
            'collection_status' => (int) $data['order_status'],
            'colection_start_date' => $from,
            'colection_start_time' => (string) ($data['colection_start_time'] ?? ''),
            'colection_to_date' => $to,
            'colection_to_time' => (string) ($data['colection_to_time'] ?? ''),
            'remarks' => $data['remarks'],
        ])->save();

        OrderMaster::where('order_id', $order->order_id)->update(['order_status' => (int) $data['order_status']]);

        $this->sendTemplateEmail($order, self::EMAIL_SELF_COLLECTION, [
            '{collectionfrom}' => e(trim(($data['colection_start_date'] ?? '') . ' ' . ($data['colection_start_time'] ?? ''))),
            '{collectionto}' => e(trim(($data['colection_to_date'] ?? '') . ' ' . ($data['colection_to_time'] ?? ''))),
            '{remarks}' => nl2br(e($data['remarks'])),
        ]);

        $this->log('Order self collection updated', ['id' => $order->order_id, 'status' => (int) $data['order_status']]);

        return redirect('/admin/orders')->with('success', 'Order - Self Collection Successfully Updated!');
    }

    // ---------------------------------------------------------------- single delivery

    public function singledelivery($id)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($id);
        if (OrderDeliveryInfo::where('order_id', $order->order_id)->exists()) {
            return redirect('/admin/orders/' . $order->order_id . '/deliverytrack');
        }

        return $this->deliveryForm($order, null);
    }

    public function updatesingledelivery(Request $request)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($request->input('orderid'));
        $data = $this->validatedDelivery($request, true);
        $status = (int) $data['order_status'];

        if ($status === 2 && OrderDeliveryInfo::where('order_id', $order->order_id)->exists()) {
            return redirect('/admin/orders/' . $order->order_id . '/deliverytrack')->with('error', 'This order was already shipped.');
        }

        $trackingNumber = $this->trackingNumber($order, $data);

        DB::transaction(function () use ($order, $data, $status, $trackingNumber) {
            if ($status === 2) {
                $infoId = DB::table('order_delivery_info')->insertGetId($this->deliveryColumns($data, $trackingNumber) + [
                    'order_id' => $order->order_id,
                    'order_status' => $status,
                    'status' => $status,
                    'shipment_appdt' => now(),
                    'delivered_date' => now()->toDateString(),
                    'next_delivery_date' => $data['next_delivery_date'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // the whole order goes in this one delivery
                $rows = OrderDetails::where('order_id', $order->order_id)->get(['detail_id', 'prod_id', 'prod_quantity'])
                    ->map(fn ($line) => [
                        'delivery_info_id' => $infoId, 'order_id' => $order->order_id, 'detail_id' => $line->detail_id,
                        'prod_id' => (int) $line->prod_id, 'quantity' => (int) $line->prod_quantity, 'status' => 1,
                        'created_at' => now(), 'updated_at' => now(),
                    ])->all();
                if ($rows) {
                    DB::table('order_delivery_details')->insert($rows);
                }
            }

            OrderMaster::where('order_id', $order->order_id)->update(['ship_tracking_number' => $trackingNumber, 'order_status' => $status]);
        });

        if ($status === 2) {
            $this->sendStatusEmail($order, 'Shipped');
        }

        $this->log('Order delivery updated', ['id' => $order->order_id, 'status' => $status, 'shipping_by' => $data['shipping_by'], 'tracking' => $trackingNumber]);

        return redirect('/admin/orders')->with('success', 'Order Status Successfully Updated!');
    }

    public function deliverytrack($id)
    {
        $this->authorizeAction(self::ORDERS, 'View');

        $order = $this->find($id);
        $delivery = OrderDeliveryInfo::where('order_id', $order->order_id)->orderBy('delivery_id')->first();

        return view('admin.order.deliverytrack', [
            'order' => $order,
            'orderdetails' => OrderDetails::where('order_id', $order->order_id)->get(),
            'delivery' => $delivery,
        ]);
    }

    public function trackorder($deliveryId)
    {
        $this->authorizeAction(self::ORDERS, 'View');

        $info = OrderDeliveryInfo::where('delivery_id', (int) $deliveryId)->firstOrFail();
        abort_if((string) $info->ship_tracking_number === '', 404);

        $authKey = $this->ninjaAuthKey();
        abort_if($authKey === '', 503, 'Ninja Van is not available right now.');

        // Ninja Van's waybill PDF, sent by the model as it comes
        (new Order())->TrackOrder($authKey, $info->ship_tracking_number);
    }

    // ---------------------------------------------------------------- multiple deliveries

    public function multipledelivery($id)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($id);
        $orderdetails = OrderDetails::where('order_id', $order->order_id)->get();
        $deliveries = OrderDeliveryInfo::where('order_id', $order->order_id)->orderBy('delivery_id')->get();
        $deliveryItems = OrderDeliveryDetails::where('order_id', $order->order_id)->get(['delivery_info_id', 'detail_id', 'quantity'])->groupBy('delivery_info_id');

        return view('admin.order.multipledelivery', [
            'order' => $order,
            'orderdetails' => $orderdetails,
            'progress' => OrderMaster::deliveryProgress($order->order_id),
            'orderdeliveryinfo' => $deliveries,
            'deliveryItems' => $deliveryItems,
            'lineNames' => $orderdetails->pluck('prod_name', 'detail_id'),
        ]);
    }

    public function updatemultipledelivery(Request $request)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($request->input('orderid'));
        $back = '/admin/orders/' . $order->order_id . '/multipledelivery';
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['delivery', 'refund'])],
            'next_delivery_date' => ['nullable', 'string', 'max:50'],
            'prodids' => ['required', 'array', 'min:1'],
            'prodids.*' => ['integer'],
        ], ['prodids.required' => 'Please select the items.']);

        $nextDate = $this->parseDate($data['next_delivery_date'] ?? null);
        if ($nextDate === false) {
            return redirect($back)->withErrors(['next_delivery_date' => 'Please enter a valid next delivery date.']);
        }

        // Each selected line: a quantity from 1 up to what is not delivered or refunded yet
        $lines = OrderDetails::where('order_id', $order->order_id)->whereIn('detail_id', array_map('intval', $data['prodids']))->get(['detail_id', 'prod_id', 'prod_name', 'prod_quantity']);
        $progress = OrderMaster::deliveryProgress($order->order_id);
        $rows = [];
        foreach ($lines as $line) {
            $done = ($progress[$line->detail_id]['delivered'] ?? 0) + ($progress[$line->detail_id]['refunded'] ?? 0);
            $left = (int) $line->prod_quantity - $done;
            $qty = filter_var($request->input('detail_id_' . $line->detail_id), FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 1 || $qty > $left) {
                return redirect($back)->withErrors(['prodids' => "{$line->prod_name}: choose 1 to {$left}."]);
            }
            $rows[] = ['detail_id' => $line->detail_id, 'prod_id' => (int) $line->prod_id, 'quantity' => $qty];
        }
        if (!$rows) {
            return redirect($back)->withErrors(['prodids' => 'Please select the items.']);
        }

        $status = $data['bulk_action'] === 'delivery' ? 1 : 2;
        DB::transaction(function () use ($order, $rows, $status, $nextDate) {
            $infoId = DB::table('order_delivery_info')->insertGetId([
                'order_id' => $order->order_id, 'order_status' => $status, 'status' => $status,
                'shipment_appdt' => now(), 'delivered_date' => now()->toDateString(), 'next_delivery_date' => $nextDate,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('order_delivery_details')->insert(array_map(fn ($row) => $row + [
                'delivery_info_id' => $infoId, 'order_id' => $order->order_id, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            ], $rows));
        });

        $this->log('Order ' . ($status === 1 ? 'delivery' : 'refund') . ' recorded', ['id' => $order->order_id, 'lines' => $rows]);

        return redirect($back)->with('success', 'Order Delivery Status Successfully Updated!');
    }

    public function deliveryinfo($id, $infoid)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($id);
        $info = OrderDeliveryInfo::where('delivery_id', (int) $infoid)->where('order_id', $order->order_id)->firstOrFail();

        return $this->deliveryForm($order, $info);
    }

    public function updatedeliveryinfo(Request $request)
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = $this->find($request->input('orderid'));
        $info = OrderDeliveryInfo::where('delivery_id', (int) $request->input('deliveryinfoid'))->where('order_id', $order->order_id)->firstOrFail();
        $data = $this->validatedDelivery($request, false);
        $trackingNumber = $this->trackingNumber($order, $data);

        OrderDeliveryInfo::where('delivery_id', $info->delivery_id)->update($this->deliveryColumns($data, $trackingNumber));

        $this->log('Order delivery info updated', ['id' => $order->order_id, 'delivery_id' => $info->delivery_id, 'tracking' => $trackingNumber]);

        return redirect('/admin/orders/' . $order->order_id . '/multipledelivery')->with('success', 'Delivery Info Successfully Updated!');
    }

    // ---------------------------------------------------------------- order lines and totals (AJAX, order page)

    public function removeOrderItems(Request $request, OrderServices $orderServices): JsonResponse
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = OrderMaster::where('order_id', (int) $request->input('order_id'))->first();
        if (!$order) {
            return $this->fail('Order is not found.');
        }
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('items', []))));
        $lines = OrderDetails::where('order_id', $order->order_id)->whereIn('detail_id', $ids)->get(['detail_id', 'prod_name', 'prod_quantity', 'prod_unit_price']);
        if ($lines->isEmpty()) {
            return $this->fail('Please select an item.');
        }
        if (OrderDetails::where('order_id', $order->order_id)->count() <= $lines->count()) {
            return $this->fail("Can't remove all items.");
        }

        DB::transaction(function () use ($order, $lines, $orderServices) {
            $order = OrderMaster::where('order_id', $order->order_id)->lockForUpdate()->first();
            $this->saveOrderHistory($order, $orderServices);
            $removed = $lines->sum(fn ($line) => (int) $line->prod_quantity * (float) $line->prod_unit_price);
            OrderDetails::where('order_id', $order->order_id)->whereIn('detail_id', $lines->pluck('detail_id'))->delete();
            $this->bumpRevision($order, ['payable_amount' => round((float) $order->payable_amount - $removed, 2)]);
        });

        $this->log('Order items removed', ['id' => $order->order_id, 'items' => $lines->map->only(['detail_id', 'prod_name', 'prod_quantity', 'prod_unit_price'])->all()]);

        return response()->json(['status' => true, 'message' => 'Successfully item has been removed']);
    }

    public function updateOrderItem(Request $request, OrderServices $orderServices): JsonResponse
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = OrderMaster::where('order_id', (int) $request->input('order_id'))->first();
        if (!$order) {
            return $this->fail('Order is not found.');
        }

        if ($request->input('action') === 'update_item') {
            $line = OrderDetails::where('order_id', $order->order_id)->where('detail_id', (int) $request->input('detail_id'))->first();
            if (!$line) {
                return $this->fail('Item is not found.');
            }
            $check = Validator::make($request->all(), [
                'quantity' => ['required', 'integer', 'min:1', 'max:999999'],
                'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
                'variant_id' => ['nullable', 'integer', 'min:0'],
            ]);
            if ($check->fails()) {
                return $this->fail($check->errors()->first());
            }

            $option = '';
            if ((int) $request->input('variant_id') > 0) {
                $option = ProductOptions::where('Id', (int) $request->input('variant_id'))->where('Prod', $line->prod_id)->value('Title');
                if ($option === null) {
                    return $this->fail('This option is not available.');
                }
            }

            DB::transaction(function () use ($order, $line, $request, $option, $orderServices) {
                $this->saveOrderHistory($order, $orderServices);
                OrderDetails::where('detail_id', $line->detail_id)->update([
                    'prod_quantity' => (int) $request->input('quantity'),
                    'prod_unit_price' => round((float) $request->input('price'), 2),
                    'prod_option' => $option,
                ]);
                $this->bumpRevision($order);
            });

            $this->log('Order item updated', ['id' => $order->order_id, 'detail_id' => $line->detail_id, 'qty' => (int) $request->input('quantity'), 'price' => (float) $request->input('price'), 'option' => $option]);
        } elseif ($request->input('action') === 'update_total') {
            $money = ['nullable', 'numeric', 'min:0', 'max:9999999'];
            $check = Validator::make($request->all(), [
                'shipping' => $money, 'fuel' => $money, 'handling' => $money, 'packaging' => $money, 'tax' => $money, 'discount' => $money,
                'tot_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
                'sub_tot_price' => $money,
            ], ['tot_price.required' => 'Please enter the grand total.']);
            if ($check->fails()) {
                return $this->fail($check->errors()->first());
            }

            $amount = fn ($field) => round((float) $request->input($field, 0), 2);
            $data = [
                'shipping_cost' => $amount('shipping'), 'fuelcharges' => $amount('fuel'), 'handlingfee' => $amount('handling'),
                'packaging_fee' => $amount('packaging'), 'tax_collected' => $amount('tax'), 'discount_amount' => $amount('discount'),
                'payable_amount' => $amount('tot_price'),
            ];
            // An edited sub total is kept where the database has the column (see orderPage)
            if ($this->hasStoredSubTotal() && $amount('sub_tot_price') > 0) {
                $data['sub_total'] = $amount('sub_tot_price');
            }

            DB::transaction(function () use ($order, $data, $orderServices) {
                $this->saveOrderHistory($order, $orderServices);
                $this->bumpRevision($order, $data);
            });

            $this->log('Order totals updated', ['id' => $order->order_id, 'totals' => $data, 'was' => $order->only(array_keys($data))]);
        } else {
            return $this->fail('Unknown action.');
        }

        return response()->json(['status' => true, 'message' => 'Successfully updated.']);
    }

    public function addMoreItemsToOrder(Request $request, OrderServices $orderServices): JsonResponse
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $order = OrderMaster::where('order_id', (int) $request->input('order_id'))->first();
        if (!$order) {
            return $this->fail('Order is not found.');
        }
        $check = Validator::make($request->all(), [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ], ['items.required' => 'Please add at least one item.']);
        if ($check->fails()) {
            return $this->fail($check->errors()->first());
        }

        $items = $request->input('items');
        $products = Product::notDeleted()->whereIn('Id', array_column($items, 'product_id'))->get(['Id', 'EnName', 'ProdCode', 'Weight'])->keyBy('Id');
        $options = ProductOptions::whereIn('Id', array_filter(array_map('intval', array_column($items, 'variant_id'))))->get(['Id', 'Prod', 'Title', 'Weight'])->keyBy('Id');

        $rows = [];
        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']);
            if (!$product) {
                return $this->fail('A product is not available.');
            }
            $option = null;
            if (!empty($item['variant_id'])) {
                $option = $options->get((int) $item['variant_id']);
                if (!$option || (int) $option->Prod !== (int) $product->Id) {
                    return $this->fail($product->EnName . ': this option is not available.');
                }
            }
            $rows[] = [
                'order_id' => $order->order_id,
                'prod_id' => $product->Id,
                'prod_name' => $product->EnName,
                'prod_option' => $option?->Title,
                'prod_code' => $product->ProdCode,
                'prod_quantity' => (int) $item['quantity'],
                'prod_unit_price' => round((float) $item['unit_price'], 2),
                'Weight' => $option ? $option->Weight : $product->Weight,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        // The amount added to the grand total, from the lines (not the total the page sent)
        $added = round(array_sum(array_map(fn ($row) => $row['prod_quantity'] * $row['prod_unit_price'], $rows)), 2);

        DB::transaction(function () use ($order, $rows, $added, $orderServices) {
            $order = OrderMaster::where('order_id', $order->order_id)->lockForUpdate()->first();
            $this->saveOrderHistory($order, $orderServices);
            OrderDetails::insert($rows);
            $this->bumpRevision($order, ['payable_amount' => round((float) $order->payable_amount + $added, 2)]);
        });

        $this->log('Order items added', ['id' => $order->order_id, 'added' => $added, 'items' => array_map(fn ($r) => array_intersect_key($r, array_flip(['prod_id', 'prod_option', 'prod_quantity', 'prod_unit_price'])), $rows)]);

        return response()->json(['status' => true, 'message' => 'Successfully order has been updated.']);
    }

    /** Product search of "Add New Item" (select2): active products by name or code. */
    public function searchProd(Request $request): JsonResponse
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $term = trim((string) $request->input('term', ''));
        if ($term === '') {
            return response()->json(['results' => []]);
        }
        $like = '%' . addcslashes($term, '%_\\') . '%';

        $products = Product::where('ProdStatus', Product::ACTIVE)
            ->where(fn ($q) => $q->where('EnName', 'like', $like)->orWhere('ProdCode', 'like', $like))
            ->orderBy('EnName')->limit(50)->get(['Id', 'EnName'])
            ->map(fn ($p) => ['id' => $p->Id, 'text' => $p->EnName]);

        return response()->json(['results' => $products]);
    }

    public function fetchOtionsAndPrice(Request $request): JsonResponse
    {
        $this->authorizeAction(self::ORDERS, 'Edit');

        $product = Product::notDeleted()->find((int) $request->input('product_id'));
        if (!$product) {
            return $this->fail('Product is not found.');
        }

        $variants = ProductOptions::where('Prod', $product->Id)->where('Status', ProductOptions::ACTIVE)->get();
        // without options: the product's price for a guest (with options the option decides it, see setOptionPrice)
        $itemPrice = $variants->isEmpty() ? (new \App\Models\Price())->getDiscountPrice($product->Id) : 0;

        return response()->json(['status' => true, 'data' => ['variants' => $variants, 'item_price' => $itemPrice]]);
    }

    // ---------------------------------------------------------------- list helpers

    /** The filters from the query (and remembered), or the remembered ones; ?clear=1 forgets them. */
    private function rememberFilters(Request $request, string $sessionKey): array
    {
        if ($request->query('clear')) {
            Session::forget($sessionKey);
        } elseif (array_intersect(self::FILTERS, array_keys($request->query()))) {
            Session::put($sessionKey, $this->queryFilters($request));
        }

        return Session::get($sessionKey, []) + array_fill_keys(self::FILTERS, '');
    }

    private function queryFilters(Request $request): array
    {
        return array_map(fn ($field) => trim((string) $request->query($field, '')), array_combine(self::FILTERS, self::FILTERS));
    }

    /** The list / export query: values bound, anything that is not a valid choice ignored. */
    private function filteredOrders(array $f, bool $pending): Builder
    {
        return $this->applyFilters($pending ? $this->pendingQuery() : OrderMaster::where('order_status', '>', 0), $f, $pending ? [] : self::LIST_STATUSES);
    }

    /** The list filters on an order query (orders, pending orders or archives); $statuses: the status choices. */
    private function applyFilters(Builder $query, array $f, array $statuses): Builder
    {
        $query->where('order_id', '>', 0);

        $status = $f['order_status'] ?? '';
        if (isset($statuses[$status])) {
            $status === '2' ? $query->whereIn('order_status', [2, 3]) : $query->where('order_status', (int) $status);
        }
        if (in_array($f['order_type'] ?? '', ['1', '2'], true)) {
            $query->where('order_type', (int) $f['order_type']);
        }
        if (ctype_digit($f['start_order_num'] ?? '')) {
            $query->where('order_id', '>=', (int) $f['start_order_num']);
        }
        if (ctype_digit($f['end_order_num'] ?? '')) {
            $query->where('order_id', '<=', (int) $f['end_order_num']);
        }
        if ($from = $this->isoDate($f['orderfrom'] ?? '')) {
            $query->whereDate('date_entered', '>=', $from);
        }
        if ($to = $this->isoDate($f['orderto'] ?? '')) {
            $query->whereDate('date_entered', '<=', $to);
        }

        $column = self::SEARCH_COLUMNS[$f['filter_column'] ?? ''] ?? null;
        if ($column && ($f['filter_srch_val'] ?? '') !== '') {
            ($f['filter_srch_type'] ?? '') === '1'
                ? $query->where($column, $f['filter_srch_val'])
                : $query->where($column, 'like', '%' . addcslashes($f['filter_srch_val'], '%_\\') . '%');
        }
        if (($f['pay_method'] ?? '') !== '') {
            $query->where('pay_method', $f['pay_method']);
        }
        if (in_array($f['order_from'] ?? '', ['0', '1'], true)) {
            $query->where('order_from', (int) $f['order_from']);
        }

        [$sortBy, $direction] = self::SORTS[$f['sort_column'] ?? ''] ?? ['date_entered', 'desc'];

        return $query->orderBy($sortBy, $direction)->orderBy('order_id', 'desc');
    }

    /** Unpaid online orders and quotations. */
    private function pendingQuery(): Builder
    {
        return OrderMaster::where('order_type', '>', 0)->where('order_status', 0);
    }

    private function listView(string $view, Builder $query, array $filters, array $modules, array $warnings)
    {
        if (!$this->hasArchiveTables() && $this->can($modules, 'Delete')) {
            array_unshift($warnings, ['danger', 'The archive tables (order_master_backup, order_details_backup) are missing, so Delete will not work. Run the database migrations.']);
        }

        return view($view, [
            'warnings' => $warnings,
            'orders' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'filters' => $filters,
            'selfCollection' => $this->selfCollectionMethods(),
            'payMethods' => OrderMaster::where('pay_method', '!=', '')->distinct()->orderBy('pay_method')->pluck('pay_method'),
            'rights' => $this->rights($modules),
            // the links on the rows open the order pages (module 21)
            'orderRights' => $this->rights(self::ORDERS),
        ]);
    }

    // ---------------------------------------------------------------- data warnings
    // Each warning is [bootstrap alert type, text, optional link, link text]. Every check is one query over the open orders,
    // whatever the number of orders on the page.

    /** Days a paid order may wait for shipping before the list warns about it. */
    private const SHIPPING_OVERDUE_DAYS = 7;

    private function orderListWarnings(): array
    {
        $warnings = [];

        $overdue = OrderMaster::where('order_status', 1)->where('date_entered', '<', now()->subDays(self::SHIPPING_OVERDUE_DAYS))->count();
        if ($overdue > 0) {
            $warnings[] = ['warning', $overdue . ' paid ' . str('order')->plural($overdue) . ' waiting for shipping for more than ' . self::SHIPPING_OVERDUE_DAYS
                . ' days.', url('admin/orders?order_status=1&sort_column=1'), 'Show them, oldest first'];
        }

        $noLines = OrderMaster::where('order_status', 1)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('order_details')->whereColumn('order_details.order_id', 'order_master.order_id'))
            ->pluck('order_id');
        if ($noLines->isNotEmpty()) {
            $warnings[] = ['danger', 'Paid ' . str('order')->plural($noLines->count()) . ' with no items: order id ' . $noLines->take(10)->implode(', ')
                . ($noLines->count() > 10 ? ' ...' : '') . '.'];
        }

        return array_merge($warnings, $this->shippingMethodWarnings(OrderMaster::whereIn('order_status', [1, 9]), 'paid orders not yet shipped or collected'));
    }

    private function pendingListWarnings(): array
    {
        $warnings = [];

        $expired = $this->pendingQuery()->where('order_type', OrderMaster::TYPE_QUOTATION)->where('quotation_status', 0)
            ->where('created_at', '<', \App\Services\Quotations::expiredBefore())->count();
        if ($expired > 0) {
            $warnings[] = ['info', $expired . ' unpaid ' . str('quotation')->plural($expired) . ' past ' . ($expired === 1 ? 'its' : 'their')
                . ' validity: the customer can no longer pay ' . ($expired === 1 ? 'it' : 'them') . ' online.'];
        }

        return array_merge($warnings, $this->shippingMethodWarnings($this->pendingQuery(), 'unpaid orders and quotations'));
    }

    /** Open orders whose shipping method was made inactive, deleted or removed since they were placed. */
    private function shippingMethodWarnings(Builder $openOrders, string $which): array
    {
        $counts = $openOrders->whereNotIn('ship_method', $this->activeShippingMethods() ?: [0])
            ->selectRaw('ship_method, COUNT(*) AS total')->groupBy('ship_method')->pluck('total', 'ship_method');
        if ($counts->isEmpty()) {
            return [];
        }

        $methods = $this->shippingMethods();
        $list = $counts->map(fn ($total, $id) => ($methods[$id][0] ?? 'Unknown method #' . $id) . ' (' . $total . ')')->implode(', ');

        return [['warning', ucfirst($which) . ' use a shipping method that is no longer active: ' . $list . '. Check with the customer how the order is delivered.']];
    }

    private function archiveWarnings(): array
    {
        $warnings = [];

        // a delete that copied the order but did not remove it (the order is on both lists)
        $both = OrderMasterBackup::whereExists(fn ($q) => $q->select(DB::raw(1))->from('order_master')->whereColumn('order_master.order_id', 'order_master_backup.order_id'))
            ->pluck('order_id');
        if ($both->isNotEmpty()) {
            $warnings[] = ['warning', 'Also still in the orders (not fully deleted): order id ' . $both->take(10)->implode(', ') . ($both->count() > 10 ? ' ...' : '') . '.'];
        }

        $noLines = OrderMasterBackup::whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('order_details_backup')->whereColumn('order_details_backup.order_id', 'order_master_backup.order_id'))
            ->count();
        if ($noLines > 0) {
            $warnings[] = ['info', $noLines . ' deleted ' . str('order')->plural($noLines) . ' without archived items: the items were not kept when ' . ($noLines === 1 ? 'it was' : 'they were') . ' deleted.'];
        }

        if (!$this->hasArchiveColumns()) {
            $warnings[] = ['info', 'When and by whom an order was deleted is not recorded yet. Run the database migrations.'];
        }

        return $warnings;
    }

    private function archivedOrderNotice(OrderMaster $order): array
    {
        $attributes = $order->getAttributes();
        $when = !empty($attributes['archived_at']) ? ' on ' . Carbon::parse($attributes['archived_at'])->format('d M Y h:i A') : '';
        $by = !empty($attributes['archived_by']) ? ' by ' . ($this->adminNames(collect([$attributes['archived_by']]))[(int) $attributes['archived_by']] ?? 'admin #' . $attributes['archived_by']) : '';

        return [['secondary', 'This order was deleted' . $when . $by . '. It is kept here for reference and cannot be changed.']];
    }

    /** Problems on one order, for the order pages. */
    private function orderWarnings(OrderMaster $order, Collection $lines, Collection $options, float $subTotal): array
    {
        $warnings = [];
        $open = in_array((int) $order->order_status, [0, 1, 9], true);

        if ($lines->isEmpty()) {
            $warnings[] = ['danger', 'This order has no items.'];
        }

        if ($open) {
            $method = $this->shippingMethods()[(int) $order->ship_method] ?? null;
            if (!$method || $method[1] !== 1) {
                $warnings[] = ['warning', 'The shipping method of this order (' . ($method[0] ?? 'id ' . $order->ship_method) . ') is ' . ($method ? 'no longer active' : 'deleted') . '.'];
            }

            $products = Product::whereIn('Id', $lines->pluck('prod_id')->unique())->pluck('ProdStatus', 'Id');
            foreach ($lines as $line) {
                $status = $products[$line->prod_id] ?? null;
                if ($status === null || (int) $status !== Product::ACTIVE) {
                    $warnings[] = ['warning', '"' . $line->prod_name . '" is ' . ($status === null ? 'no longer in the product list' : ((int) $status === Product::DELETED ? 'deleted' : 'inactive')) . ' in Products.'];
                } elseif ($line->prod_option !== '' && $line->prod_option !== null
                    && !($options[$line->prod_id] ?? collect())->contains(fn ($o) => (int) $o->Status === ProductOptions::ACTIVE && trim($o->Title) === trim($line->prod_option))) {
                    $warnings[] = ['warning', 'The option "' . $line->prod_option . '" of "' . $line->prod_name . '" is no longer an active option of the product.'];
                }
            }
        }

        // line prices include GST; the sub total does not
        $itemsTotal = round($lines->sum(fn ($l) => (float) $l->prod_quantity * (float) $l->prod_unit_price), 2);
        $expected = round($subTotal + (float) $order->tax_collected, 2);
        if ($lines->isNotEmpty() && abs($itemsTotal - $expected) > 0.05) {
            $warnings[] = ['info', 'The items add up to S$' . number_format($itemsTotal, 2) . ', but Sub Total + GST is S$' . number_format($expected, 2) . '. Check the totals.'];
        }

        return $warnings;
    }

    private function exportCsv(Builder $query)
    {
        $shippingNames = $this->shippingNames();
        $orderServices = app(OrderServices::class);

        return response()->streamDownload(function () use ($query, $shippingNames, $orderServices) {
            $fp = fopen('php://output', 'w');
            fputcsv($fp, ['Order #', 'Date & Time', 'Payable Amount', 'Tax', 'Shipping Cost', 'Packaging Fee', 'Discount Amount', 'Shipping Method', 'Payment Method', 'Order Status', 'Billing First Name', 'Billing Last Name', 'Billing Address1', 'Billing Address2', 'Billing City', 'Billing State', 'Billing Country', 'Billing Zip', 'Billing Email', 'Shipping First Name', 'Shipping Last Name', 'Shipping Address1', 'Shipping Address2', 'Shipping City', 'Shipping State', 'Shipping Country', 'Shipping Zip', 'Shipping Email']);

            $query->chunk(500, function ($orders) use ($fp, $shippingNames, $orderServices) {
                foreach ($orders as $order) {
                    $shipping = $shippingNames[$order->ship_method] ?? '';
                    fputcsv($fp, [
                        $orderServices->manipulateOrderNumber($order->order_id, $order->placedAt()),
                        $order->placedAt()?->format('d M Y h:i A'),
                        $order->payable_amount, $order->tax_collected, $order->shipping_cost, $order->packaging_fee, $order->discount_amount,
                        str_contains($shipping, 'Self Collection') ? 'Self Collection' : $shipping,
                        $order->pay_method,
                        $order->statusLabel(),
                        $order->bill_fname, $order->bill_lname, $order->bill_ads1, $order->bill_ads2, $order->bill_city, $order->bill_state, $order->bill_country, $order->bill_zip, $order->bill_email,
                        $order->ship_fname, $order->ship_lname, $order->ship_ads1, $order->ship_ads2, $order->ship_city, $order->ship_state, $order->ship_country, $order->ship_zip, $order->ship_email,
                    ]);
                }
            });

            fclose($fp);
        }, 'orders_' . date('YmdHis') . '.csv', ['Content-Type' => 'text/csv']);
    }

    // ---------------------------------------------------------------- order page helpers

    private function orderPage(string $view, OrderMaster $order, bool $canEdit, string $backTo = 'admin/orders', bool $archived = false)
    {
        $orderdetails = ($archived ? OrderDetailsBackup::query() : OrderDetails::query())->where('order_id', $order->order_id)->orderBy('detail_id')->get();
        $countries = Country::whereIn('countrycode', array_filter([$order->ship_country, $order->bill_country]))->get()->keyBy('countrycode');
        $derivedSubTotal = ((float) $order->payable_amount + (float) $order->discount_amount)
            - ((float) $order->shipping_cost + (float) $order->packaging_fee + (float) $order->tax_collected + (float) $order->fuelcharges + (float) $order->handlingfee);
        // A stored, edited sub total (when the database has order_master.sub_total), else the one worked out from the totals
        $subTotal = round($this->hasStoredSubTotal() && (float) ($order->getAttributes()['sub_total'] ?? 0) != 0 ? (float) $order->sub_total : $derivedSubTotal, 2);
        // every option of the lines' products (for the warnings), product id => options
        $options = $archived ? collect() : ProductOptions::whereIn('Prod', $orderdetails->pluck('prod_id')->unique())->where('Status', '!=', ProductOptions::DELETED)
            ->get(['Id', 'Prod', 'Title', 'Status'])->groupBy('Prod');

        return view($view, [
            'orders' => $order,
            'id' => $order->order_id,
            'orderNumber' => trim($order->displayNumber() . $order->order_alt_text),
            'orderdetails' => $orderdetails,
            'progress' => OrderMaster::deliveryProgress($order->order_id),
            'orderdeliveryinfo' => OrderDeliveryInfo::where('order_id', $order->order_id)->orderBy('delivery_id', 'desc')->first(),
            'shipCountryData' => $countries->get($order->ship_country),
            'billCountryData' => $countries->get($order->bill_country),
            'settings' => $this->settings(),
            'shippingName' => $this->shippingNames()[$order->ship_method] ?? '',
            'coupon' => $order->discount_id > 0 ? Couponcode::find($order->discount_id) : null,
            'subTotal' => $subTotal,
            'subTotalEditable' => $this->hasStoredSubTotal(),
            'canEdit' => $canEdit,
            // the active options of each line's product, for changing a line's option
            'lineOptions' => $canEdit
                ? $options->map(fn ($list) => $list->filter(fn ($o) => (int) $o->Status === ProductOptions::ACTIVE)->values())->filter->isNotEmpty()
                : collect(),
            'warnings' => $archived ? $this->archivedOrderNotice($order) : $this->orderWarnings($order, $orderdetails, $options, $subTotal),
            // Back: the list the page belongs to (it shows again with its remembered filters)
            'backUrl' => url($backTo),
        ]);
    }

    private function deliveryForm(OrderMaster $order, ?OrderDeliveryInfo $info)
    {
        $paddedInfo = $info ? str_pad((string) $info->delivery_id, 4, '0', STR_PAD_LEFT) : '';

        return view('admin.order.delivery', [
            'order' => $order,
            'info' => $info,
            'orderNumber' => $order->displayNumber(),
            'trackingid' => $order->order_id . $paddedInfo,
            'countries' => Country::where('country_status', 1)->orderBy('countryname')->get(['countryid', 'countryname', 'countrycode']),
        ]);
    }

    private function validatedDelivery(Request $request, bool $withStatus): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $rules = [
            'shipping_by' => ['required', Rule::in(self::SHIPPERS)],
            'requested_tracking_number' => ['required', 'string', 'max:100'],
            'size' => ['nullable', Rule::in(self::NINJA_BOXES)],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'ship_ads1' => ['required', 'string', 'max:255'],
            'ship_ads2' => $text,
            'ship_country' => ['required', 'integer', Rule::exists('country', 'countryid')],
            'ship_zip' => ['required', 'string', 'max:50'],
            'ship_mobile' => ['nullable', 'string', 'max:50'],
            'pickup_instruction' => ['nullable', 'string', 'max:255'],
            'delivery_instructions' => ['nullable', 'required_if:shipping_by,Ninja Van', 'string', 'max:2000'],
            'next_delivery_date' => ['nullable', 'string', 'max:50'],
        ];
        if ($withStatus) {
            $rules['order_status'] = ['required', Rule::in(['0', '1', '2'])];
        }
        $data = $request->validate($rules);

        $data['next_delivery_date'] = $this->parseDate($data['next_delivery_date'] ?? null) ?: null;

        return $data;
    }

    private function deliveryColumns(array $data, string $trackingNumber): array
    {
        return [
            'ship_tracking_number' => $trackingNumber,
            'shipping_by' => $data['shipping_by'],
            'size' => $data['size'] ?? null,
            'weight' => $data['weight'] ?? null,
            'ship_ads1' => $data['ship_ads1'],
            'ship_ads2' => $data['ship_ads2'] ?? null,
            'ship_country' => $data['ship_country'],
            'ship_zip' => $data['ship_zip'],
            'ship_mobile' => $data['ship_mobile'] ?? null,
            'pickup_instruction' => $data['pickup_instruction'] ?? null,
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
        ];
    }

    /** Ninja Van books the delivery and gives the tracking number; otherwise the one entered. */
    private function trackingNumber(OrderMaster $order, array $data): string
    {
        $requested = $data['requested_tracking_number'];
        if ($data['shipping_by'] !== 'Ninja Van' || ($authKey = $this->ninjaAuthKey()) === '') {
            return $requested;
        }

        $tracking = (string) (new Order())->getTrackingNumber($authKey, $requested, trim($order->ship_fname . ' ' . $order->ship_lname), $order->ship_email,
            $data['ship_mobile'] ?? '', $data['ship_ads1'], $data['ship_ads2'] ?? '', $data['ship_zip'], $data['pickup_instruction'] ?? '',
            $data['delivery_instructions'] ?? '', $data['weight'] ?? '', $data['size'] ?? '');

        return $tracking !== '' ? $tracking : $requested;
    }

    private function ninjaAuthKey(): string
    {
        if (!Session::has('ninja_authkey')) {
            Session::put('ninja_authkey', (string) (new Order())->getAuthKey());
        }

        return (string) Session::get('ninja_authkey');
    }

    // ---------------------------------------------------------------- changes to an order

    /** Moves the order and its lines to the archive tables (Archives page), in one transaction. */
    private function archive(OrderMaster $order): void
    {
        abort_unless($this->hasArchiveTables(), 500, 'The archive tables are missing: the order was not deleted.');

        DB::transaction(function () use ($order) {
            foreach (['order_master' => 'order_master_backup', 'order_details' => 'order_details_backup'] as $table => $backup) {
                // the columns both tables have (the live backup tables may be older than the order tables)
                $columns = implode(', ', array_map(fn ($c) => '`' . $c . '`', array_intersect(Schema::getColumnListing($table), Schema::getColumnListing($backup))));
                DB::insert("INSERT INTO `$backup` ($columns) SELECT $columns FROM `$table` WHERE order_id = ?", [$order->order_id]);
            }
            if ($this->hasArchiveColumns()) {
                DB::table('order_master_backup')->where('order_id', $order->order_id)
                    ->update(['archived_at' => now(), 'archived_by' => Auth::guard('admin')->id()]);
            }
            OrderDetails::where('order_id', $order->order_id)->delete();
            OrderMaster::where('order_id', $order->order_id)->delete();
        });

        $this->log('Order deleted (archived)', ['id' => $order->order_id, 'number' => $order->displayNumber(), 'amount' => $order->payable_amount, 'status' => (int) $order->order_status]);
    }

    /** The order and its lines as they were, before a change (order_update_history). */
    private function saveOrderHistory(OrderMaster $order, OrderServices $orderServices): void
    {
        OrderUpdateHistory::create([
            'order_id' => $order->order_id,
            'order_no' => $orderServices->manipulateOrderNumber($order->order_id, $order->date_entered) . trim((string) $order->order_alt_text),
            'order_data' => serialize($order->toArray()),
            'order_items' => serialize(OrderDetails::where('order_id', $order->order_id)->get()->toArray()),
        ]);
    }

    /** One more change: the order number gets the next letter (A, B, ...). */
    private function bumpRevision(OrderMaster $order, array $set = []): void
    {
        $times = (int) $order->order_updated_times;

        OrderMaster::where('order_id', $order->order_id)->update($set + [
            'order_updated_times' => $times + 1,
            'order_alt_text' => range('A', 'Z')[$times] ?? '',
        ]);
    }

    private function refundAtome(OrderMaster $order): void
    {
        $method = PaymentMethods::where('id', 7)->orWhere('payment_name', 'LIKE', '%Atome')->first();
        if (!$method) {
            Log::warning('Atome refund skipped: no Atome payment method', ['order_id' => $order->order_id]);
            return;
        }
        $live = $method->payment_mode === 'live';
        $baseUrl = rtrim((string) ($live ? $method->live_url : $method->testing_url), '/');
        $auth = 'Authorization: Basic ' . base64_encode(($live ? $method->api_key : $method->test_api_key) . ':' . ($live ? $method->api_signature : $method->test_api_signature));

        $post = function (string $url, array $payload) use ($auth) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', $auth],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
            ]);
            $result = curl_exec($ch);
            curl_close($ch);

            return $result ? json_decode($result) : null;
        };

        $authResult = $post($baseUrl . '/auth', ['callbackUrl' => 'https://hardwarecity.asia/atomecallback', 'countryCode' => 'SG']);
        if (($authResult->code ?? null) !== 'SUCCESS') {
            Log::warning('Atome refund: authentication failed', ['order_id' => $order->order_id, 'response' => $authResult]);
            return;
        }

        $refund = $post($baseUrl . '/payments/' . $order->order_id . '/refund', [
            'refundId' => $order->order_id,
            'refundAmount' => (int) round((float) $order->payable_amount * 100),
        ]);
        Log::info('Atome refund requested', ['order_id' => $order->order_id, 'amount' => $order->payable_amount, 'response' => $refund]);
    }

    private function sendStatusEmail(OrderMaster $order, string $statusText): void
    {
        $button = '<a href="' . url('/invoice/' . $order->order_id) . '" style="display: inline-block; border: none; font-size: 14px; font-weight: 600;   min-width: 80px; text-decoration: none; padding: 18px 47px 14px; text-transform: uppercase; background: #343a40; color: #fffb00; line-height: normal; cursor: pointer; text-align: center;">Click Here</a>';

        $this->sendTemplateEmail($order, self::EMAIL_STATUS, ['{invoiceurl}' => $button, '{status}' => $statusText]);
    }

    /** The email template (when active) with the order's placeholders filled in, to the shipping email. */
    private function sendTemplateEmail(OrderMaster $order, int $templateType, array $extra): void
    {
        $template = EmailTemplate::where('template_type', $templateType)->where('status', 1)->first();
        if (!$template || trim((string) $order->ship_email) === '') {
            return;
        }

        $settings = $this->settings();
        $vars = $extra + [
            '{companyname}' => (string) $settings?->company_name,
            '{orderid}' => $order->displayNumber(),
            '{customername}' => e(trim($order->ship_fname . ' ' . $order->ship_lname)),
            '{logo}' => '<img src="' . url('/img/logo.png') . '">',
        ];

        try {
            Mail::to($order->ship_email)->send(new TemplateMail(strtr((string) $template->subject, $vars), strtr((string) $template->content, $vars)));
        } catch (\Throwable $e) {
            Log::warning('Order email not sent', ['order_id' => $order->order_id, 'template' => $templateType, 'error' => $e->getMessage()]);
        }
    }

    private function sendStatusSms(OrderMaster $order, string $statusText): void
    {
        try {
            (new SMS())->sendSMS($order->ship_mobile, $order->ship_country, $order->displayNumber(), $statusText);
        } catch (\Throwable $e) {
            Log::warning('Order SMS not sent', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
        }
    }

    // ---------------------------------------------------------------- small helpers

    private function find($id): OrderMaster
    {
        return OrderMaster::where('order_id', (int) $id)->firstOrFail();
    }

    private function findPending($id): OrderMaster
    {
        return $this->pendingQuery()->where('order_id', (int) $id)->firstOrFail();
    }

    private function ids(Request $request): array
    {
        return array_values(array_filter(array_map('intval', (array) $request->input('orderids', []))));
    }

    private function settings(): ?Settings
    {
        return once(fn () => Settings::where('id', 1)->first());
    }

    /** ShippingMethods Id => [name, Status], read once per request. */
    private function shippingMethods(): array
    {
        return once(fn () => ShippingMethods::get(['Id', 'EnName', 'Status'])
            ->mapWithKeys(fn ($m) => [(int) $m->Id => [(string) $m->EnName, (int) $m->Status]])->all());
    }

    /** ShippingMethods Id => name, for the lists and the order page. */
    private function shippingNames(): array
    {
        return array_map(fn ($m) => $m[0], $this->shippingMethods());
    }

    private function activeShippingMethods(): array
    {
        return array_keys(array_filter($this->shippingMethods(), fn ($m) => $m[1] === 1));
    }

    /** Ids of the shipping methods that are self collection. */
    private function selfCollectionMethods(): array
    {
        return array_keys(array_filter($this->shippingNames(), fn ($name) => str_contains((string) $name, 'Self Collection')));
    }

    private function hasArchiveTables(): bool
    {
        return once(fn () => Schema::hasTable('order_master_backup') && Schema::hasTable('order_details_backup'));
    }

    /** archived_at / archived_by on order_master_backup (added by a migration). */
    private function hasArchiveColumns(): bool
    {
        return once(fn () => $this->hasArchiveTables() && Schema::hasColumn('order_master_backup', 'archived_by'));
    }

    /** Admin id => name, for the given ids. */
    private function adminNames(Collection $ids): array
    {
        $ids = $ids->filter()->map(fn ($id) => (int) $id)->unique()->values();

        return $ids->isEmpty() ? [] : \App\Models\Admin::whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private function hasStoredSubTotal(): bool
    {
        return once(fn () => Schema::hasColumn('order_master', 'sub_total'));
    }

    /** Y-m-d of a date the date pickers give ("22 December, 2026", "2026-12-22"); null when empty, false when not a date. */
    private function parseDate(?string $value): string|null|false
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse(str_replace(',', '', $value))->toDateString();
        } catch (\Throwable) {
            return false;
        }
    }

    /** A strict Y-m-d (the list's date filters), else null. */
    private function isoDate(string $value): ?string
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function fail(string $message): JsonResponse
    {
        // 200 with status false: the order page shows the message (it has no error handler)
        return response()->json(['status' => false, 'message' => $message]);
    }

    private function log(string $message, array $context): void
    {
        Log::info($message, $context + ['by_admin_id' => Auth::guard('admin')->id()]);
    }

    /** View, Edit, Delete, Bulk Action and Export CSV of these modules (any of them). */
    private function rights(array $modules): array
    {
        return [
            'view' => $this->can($modules, 'View'),
            'edit' => $this->can($modules, 'Edit'),
            'delete' => $this->can($modules, 'Delete'),
            'bulk' => $this->can($modules, 'Bulk Action'),
            'export' => $this->can($modules, 'Export CSV'),
        ];
    }

    private function can(array $modules, string $action): bool
    {
        $admin = Auth::guard('admin')->user();
        if (!$admin || $admin->isSuperAdmin()) {
            return true;
        }

        return (bool) array_intersect(array_map(fn ($m) => $m . '_' . $action, $modules), $admin->moduleRights());
    }

    private function authorizeAction(array $modules, string $action): void
    {
        abort_unless($this->can($modules, $action), 403, 'You do not have access to this action.');
    }
}
