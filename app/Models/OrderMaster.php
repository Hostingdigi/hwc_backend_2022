<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderMaster extends Model
{   	
	protected $table = 'order_master';
	use HasFactory;
	protected $fillable = ['is_fulfilled', 'user_id', 'order_type', 'ship_method', 'ship_tracking_number', 'pay_method', 'shipping_cost', 
		'packaging_fee', 'tax_label', 'tax_percentage', 'fuelcharge_percentage', 'fuelcharges', 'handlingfee', 'tax_collected', 
		'payable_amount', 'discount_amount', 'oauth_token', 'giftcertificate_amt', 'giftcert_id', 'discount_id', 'handling_msg', 
		'callback_number', 'order_status', 'approved_dt', 'shipment_appdt', 'cancel_dt', 'if_items_unavailabel', 'delivery_instructions', 
		'bill_fname', 'bill_lname', 'bill_email', 'bill_mobile', 'bill_fax', 'bill_landline', 'group_admin_approval', 'weight', 'size', 
		'pickup_instruction', 'delivery_instructions', 'shipping_by', 'delivery_times', 'quotation_status', 'order_from',
		'bill_compname', 'bill_name_oncard', 'dwn_link_status', 'dwn_count', 'bill_ads1', 'bill_ads2', 'bill_city', 'bill_state', 
		'bill_zip', 'bill_country', 'ship_fname', 'ship_lname', 'company', 'invoice_content', 'email_send', 'order_updated_times','order_alt_text',
		'ship_email', 'trans_id', 'error_reason', 'cc_type', 'cc_number', 'cc_cvv2', 'cc_expiry', 'pay_approved_by', 'bill_ipaddress',
		'ship_mobile', 'ship_fax', 'ship_landline', 'ship_ads1', 'ship_ads2', 'ship_country', 'ship_city', 'ship_state', 'ship_zip', 'date_entered'
	];

	public const TYPE_ORDER = 1;
	public const TYPE_QUOTATION = 2;

	/** order_status => label (2 and 3 are both "Shipped": 3 is what the bulk action and self collection set). */
	public const STATUSES = [
		0 => 'Payment Pending',
		1 => 'Paid, Shipping Pending',
		2 => 'Shipped',
		3 => 'Shipped',
		4 => 'Delivered',
		5 => 'On The Way To You',
		6 => 'Partially Delivered',
		7 => 'Partially Refunded',
		8 => 'Fully Refunded',
		9 => 'Ready For Collection',
	];

	/** quotation_status => label (quotations: order_type 2). */
	public const QUOTATION_STATUSES = [0 => 'New', 1 => 'Converted (Invoice)', 2 => 'Expired'];

	public function statusLabel(): string
	{
		if ((int) $this->order_type === self::TYPE_QUOTATION && (int) $this->order_status === 0) {
			return self::QUOTATION_STATUSES[(int) $this->quotation_status] ?? '';
		}

		return self::STATUSES[(int) $this->order_status] ?? '';
	}

	/**
	 * Delivered (status 1) and refunded (status 2) quantities of each order line, from
	 * order_delivery_details: [detail_id => ['delivered' => n, 'refunded' => n]].
	 */
	public static function deliveryProgress(int $orderId): array
	{
		$progress = [];
		foreach (OrderDeliveryDetails::where('order_id', $orderId)->get(['detail_id', 'quantity', 'status']) as $row) {
			$progress[$row->detail_id] ??= ['delivered' => 0, 'refunded' => 0];
			if ((int) $row->status === 1) {
				$progress[$row->detail_id]['delivered'] += (int) $row->quantity;
			} elseif ((int) $row->status === 2) {
				$progress[$row->detail_id]['refunded'] += (int) $row->quantity;
			}
		}

		return $progress;
	}

	// The table's key is order_id, but $primaryKey is left as "id" on purpose:
	// OrderServices::createOrder() reads $order->id after create(). Relationships
	// therefore name their keys explicitly.

	/**
	 * When the order was placed: date_entered (checkout reuses an unpaid order and refreshes it, so
	 * created_at can be the date of an earlier abandoned attempt), else created_at.
	 */
	public function placedAt(): ?\Illuminate\Support\Carbon
	{
		if ($this->date_entered) {
			return \Illuminate\Support\Carbon::parse($this->date_entered);
		}

		return $this->created_at ? \Illuminate\Support\Carbon::parse($this->created_at) : null;
	}

	/**
	 * The number customers see, the same as in the emails, the admin and the app: Ymd of placedAt() +
	 * the id padded to 4 digits. An unpaid quotation gets a "Q" in front.
	 */
	public function displayNumber(): string
	{
		$isOpenQuotation = (int) $this->order_type === 2 && (int) $this->quotation_status !== 1;

		return ($isOpenQuotation ? 'Q' : '') . app(\App\Services\OrderServices::class)->manipulateOrderNumber($this->order_id, $this->placedAt());
	}

	/**
	 * Label for the stored sub total, which excludes tax (item prices include it):
	 * "Sub Total (excl. GST)". tax_label may carry the rate, e.g. "GST (9.00%)".
	 */
	public function subtotalLabel(): string
	{
		if ((float) $this->tax_collected <= 0) {
			return 'Sub Total';
		}

		$tax = trim(preg_replace('/\s*\(.*\)\s*$/', '', (string) $this->tax_label)) ?: 'Tax';

		return 'Sub Total (excl. ' . $tax . ')';
	}

	public function customer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
	{
		return $this->belongsTo(Customer::class, 'user_id', 'cust_id');
	}

	public function details(): \Illuminate\Database\Eloquent\Relations\HasMany
	{
		return $this->hasMany(OrderDetails::class, 'order_id', 'order_id');
	}

	public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
	{
		return $this->hasMany(OrderPayment::class, 'order_id', 'order_id');
	}

	public function deliveries(): \Illuminate\Database\Eloquent\Relations\HasMany
	{
		return $this->hasMany(OrderDeliveryInfo::class, 'order_id', 'order_id');
	}

	public function coupon(): \Illuminate\Database\Eloquent\Relations\BelongsTo
	{
		return $this->belongsTo(Couponcode::class, 'discount_id', 'id');
	}
}