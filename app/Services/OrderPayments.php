<?php

namespace App\Services;

use App\Mail\TemplateMail;
use App\Models\CouponCodeUsage;
use App\Models\Country;
use App\Models\EmailTemplate;
use App\Models\OrderDetails;
use App\Models\OrderMaster;
use App\Models\OrderPayment;
use App\Models\Settings;
use App\Models\ShippingMethods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The one place an API v2 order becomes paid, whichever way the confirmation
 * arrives (app confirm call, Stripe webhook, PayPal capture, Atome check).
 * Idempotent: a second confirmation for the same order changes nothing.
 */
class OrderPayments
{
    public function __construct(private CartStore $cart)
    {
    }

    /** @return bool true if this call marked the order paid, false if it already was */
    public function markPaid(OrderMaster $order, string $transactionId): bool
    {
        $changed = DB::transaction(function () use ($order, $transactionId) {
            $paid = ['order_status' => 1, 'trans_id' => $transactionId, 'is_fulfilled' => 1];
            if ((int) $order->order_type === 2) {
                $paid['quotation_status'] = 1; // quotation paid = converted to an invoice
            }

            $updated = OrderMaster::where('order_id', $order->order_id)->where('order_status', 0)->update($paid);
            if (!$updated) {
                return false;
            }

            // The attempt that paid: the pending row, or (when the last row is a recorded decline,
            // e.g. a declined card then a good one on the same page) a new row, so the decline stays in the history.
            $latest = OrderPayment::where('order_id', $order->order_id)->latest('id')->first();
            if ($latest && (int) $latest->payment_status === 2) {
                $latest->replicate()->fill(['payment_status' => 1, 'trans_id' => $transactionId, 'error_reason' => null])->save();
            } elseif ($latest) {
                $latest->update(['payment_status' => 1, 'trans_id' => $transactionId]);
            }

            if ($order->discount_id > 0 && !CouponCodeUsage::where(['coupon_id' => $order->discount_id, 'order_id' => $order->order_id])->exists()) {
                CouponCodeUsage::insert(['coupon_id' => $order->discount_id, 'customer_id' => $order->user_id, 'order_id' => $order->order_id]);
            }

            return true;
        });

        if ($changed) {
            // A quotation is paid on its own; the customer's current cart is unrelated and stays.
            if ((int) $order->order_type !== 2) {
                $this->cart->clear((int) $order->user_id);
            }
            // The order is paid at this point; a mail / queue problem must not turn that into an error.
            try {
                $this->sendConfirmation(OrderMaster::where('order_id', $order->order_id)->first());
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $changed;
    }

    /** Order confirmation from email template type 2 (same placeholders as the v1 email). */
    private function sendConfirmation(OrderMaster $order): void
    {
        $template = EmailTemplate::where('template_type', 2)->where('status', 1)->first();
        $settings = Settings::where('id', 1)->first();
        if (!$template || !$order->bill_email) {
            return;
        }

        // Same number and date as the invoice, success page, admin and app.
        $number = $order->displayNumber();
        $money = fn ($v) => 'S$' . number_format((float) str_replace(',', '', (string) $v), 2);

        $countries = Country::whereIn('countrycode', array_filter([$order->bill_country, $order->ship_country]))->pluck('countryname', 'countrycode');
        $deliveryMethod = (string) ShippingMethods::where('Id', $order->ship_method)->value('EnName');
        $isSelfCollect = stripos($deliveryMethod, 'Self Collect') !== false;

        $address = function (string $p) use ($order, $countries) {
            $lines = [
                trim($order->{$p . '_fname'} . ' ' . $order->{$p . '_lname'}),
                $p === 'bill' ? $order->bill_compname : null,
                $order->{$p . '_ads1'},
                $order->{$p . '_ads2'},
                trim($order->{$p . '_city'} . ' ' . $order->{$p . '_state'}),
                trim(($countries[$order->{$p . '_country'}] ?? $order->{$p . '_country'}) . ($order->{$p . '_zip'} ? ' - ' . $order->{$p . '_zip'} : '')),
                trim($order->{$p . '_email'} . ($order->{$p . '_mobile'} ? ' · ' . $order->{$p . '_mobile'} : ''), ' ·'),
            ];

            return collect($lines)->filter(fn ($l) => trim((string) $l) !== '')->map(fn ($l) => e($l))->implode('<br>');
        };

        // Date, status, delivery (the template's {statusdetails} slot, empty before).
        $unavailable = [1 => 'Call Me', 2 => 'Do Not Replace', 3 => 'Replace With Similar Item(s)'][(int) $order->if_items_unavailabel] ?? null;
        $status = collect([
            // A paid quotation keeps its order id: show the quotation number it came from.
            'From Quotation' => (int) $order->order_type === 2 ? 'Q' . ltrim($number, 'Q') : null,
            'Order Date' => optional($order->placedAt())->format('d/m/Y'),
            'Status' => 'Paid, Shipping Pending',
            'Delivery Method' => $deliveryMethod,
            'If item(s) unavailable' => $unavailable,
            'Delivery Notes' => $order->delivery_instructions,
        ])->filter(fn ($v) => trim((string) $v) !== '')
            ->map(fn ($v, $k) => '<tr><td style="padding:2px 8px 2px 0;color:#666;white-space:nowrap;vertical-align:top">' . e($k) . ':</td><td style="padding:2px 0">' . e($v) . '</td></tr>')
            ->implode('');

        // Items, then the same breakdown as the invoice so the lines add up to the grand total.
        $rows = OrderDetails::where('order_id', $order->order_id)->get()->map(fn ($l) => '<tr><td style="border-bottom:1px solid #eee">' . e($l->prod_name)
            . ($l->prod_option ? '<br><span style="color:#666">Option: ' . e($l->prod_option) . '</span>' : '') . '</td><td style="text-align:center;border-bottom:1px solid #eee">' . (int) $l->prod_quantity
            . '</td><td style="text-align:right;border-bottom:1px solid #eee">' . $money($l->prod_unit_price)
            . '</td><td style="text-align:right;border-bottom:1px solid #eee">' . $money($l->prod_unit_price * $l->prod_quantity) . '</td></tr>')->implode('');

        $subtotal = (float) $order->payable_amount + (float) $order->discount_amount
            - ((float) $order->shipping_cost + (float) $order->packaging_fee + (float) $order->tax_collected + (float) $order->fuelcharges + (float) $order->handlingfee);
        $fuelPercent = rtrim(rtrim(number_format((float) $order->fuelcharge_percentage, 2), '0'), '.');
        $totals = collect([
            [$order->subtotalLabel(), $money($subtotal), true],
            [$order->tax_label ?: 'Tax', $money($order->tax_collected), true],
            ['Shipping', $money($order->shipping_cost), true], // the delivery method is shown above
            [$fuelPercent . '% Fuel Charges', $money($order->fuelcharges), (float) $order->fuelcharges > 0],
            ['Handling Fee', $money($order->handlingfee), (float) $order->handlingfee > 0],
            ['Packaging Fee', $money($order->packaging_fee), true],
            ['Discount', '-' . $money($order->discount_amount), (float) $order->discount_amount != 0],
        ])->filter(fn ($t) => $t[2])
            ->map(fn ($t) => '<tr><td colspan="3" style="text-align:right">' . e($t[0]) . '</td><td style="text-align:right">' . e($t[1]) . '</td></tr>')
            ->implode('');

        $items = '<table style="width:100%;border-collapse:collapse" cellpadding="5">'
            . '<tr style="background:#f5f5f5"><th style="text-align:left">Item</th><th>Qty</th><th style="text-align:right">Price</th><th style="text-align:right">Total</th></tr>'
            . $rows . $totals
            . '<tr><td colspan="3" style="text-align:right;border-top:2px solid #333"><b>Grand Total</b></td><td style="text-align:right;border-top:2px solid #333"><b>' . $money($order->payable_amount) . '</b></td></tr></table>';

        $replace = [
            '{companyname}' => e($settings->company_name ?? config('app.name')),
            '{companyaddress}' => nl2br(e((string) ($settings->company_address ?? ''))),
            '{customername}' => e(trim($order->bill_fname . ' ' . $order->bill_lname)),
            '{logo}' => '<img src="' . url('/front/img/logo.png') . '" alt="' . e($settings->company_name ?? config('app.name')) . '">',
            '{email}' => e($settings->admin_email ?? ''),
            '{orderid}' => e($number),
            '{paymentmethod}' => e($order->pay_method),
            '{billinginfo}' => $address('bill'),
            '{shippinginfo}' => $isSelfCollect ? e($deliveryMethod) : $address('ship'),
            '{orderdetails}' => $items,
            '{status}' => 'Paid',
            '{statusdetails}' => '<table style="font-size:inherit">' . $status . '</table>',
        ];

        // Customer in To; the shop gets a hidden copy (customers no longer see each other's / the admin address).
        $mail = Mail::to($order->bill_email);
        if (filter_var($settings->admin_email ?? '', FILTER_VALIDATE_EMAIL)) {
            $mail->bcc($settings->admin_email);
        }
        $mail->send(new TemplateMail(strtr((string) $template->subject, $replace), strtr((string) $template->content, $replace)));
    }
}
