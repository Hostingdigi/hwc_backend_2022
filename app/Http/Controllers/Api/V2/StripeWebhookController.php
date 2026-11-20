<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\OrderMaster;
use App\Models\OrderPayment;
use App\Models\Paymentlog;
use App\Services\OrderPayments;
use App\Services\Payments\StripeConfig;
use App\Services\Payments\StripePayments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /api/webhooks/stripe. In the Stripe dashboard subscribe the endpoint to the events
 * payment_intent.succeeded and payment_intent.payment_failed, and put its signing secret in
 * STRIPE_(TEST|LIVE)_WEBHOOK_SECRET (or STRIPE_WEBHOOK_SECRET).
 *
 * succeeded:      confirms the order even if the customer / app never comes back.
 * payment_failed: records the decline (card declined, 3D Secure failed, ...) in the order's payment
 *                 log and in paymentlog. Declines happen in the browser (the customer stays on the card
 *                 page and can retry), so this is the only place the server hears about them.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripePayments $stripe, OrderPayments $payments)
    {
        if (StripeConfig::webhookSecret() === '') {
            return response()->json(['message' => 'Webhook not configured.'], 503);
        }

        try {
            $event = $stripe->webhookEvent($request->getContent(), (string) $request->header('Stripe-Signature'));
        } catch (Throwable $e) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        if (! in_array($event->type, ['payment_intent.succeeded', 'payment_intent.payment_failed'], true)) {
            return response()->json(['received' => true]);
        }

        // A test-mode event must never touch orders on a live server (or the other way round).
        if ((bool) $event->livemode !== StripeConfig::isLive()) {
            Log::warning('STRIPE WEBHOOK MODE MISMATCH', ['event' => $event->id, 'event_livemode' => $event->livemode, 'server_mode' => StripeConfig::mode()]);

            return response()->json(['received' => true]);
        }

        $intent = $event->data->object;
        $order = OrderMaster::where('order_id', (int) ($intent->metadata->order_id ?? 0))->first();

        if ($event->type === 'payment_intent.payment_failed') {
            $this->recordFailure($intent, $order);

            return response()->json(['received' => true]);
        }

        if (!$order || (int) $intent->amount_received !== StripePayments::amountInCents($order)) {
            Log::warning('STRIPE WEBHOOK NOT MATCHED', ['intent' => $intent->id, 'order_id' => $intent->metadata->order_id ?? null]);

            return response()->json(['received' => true]);
        }

        $payments->markPaid($order, $intent->id);

        return response()->json(['received' => true]);
    }

    /**
     * One failed attempt: the order's pending payment-log row becomes "failed" (2) with Stripe's reason,
     * so the next attempt starts a new row (OrderServices::createOrder) and the history keeps every decline.
     * The order itself stays unpaid (order_status 0); the customer can still pay.
     */
    private function recordFailure(object $intent, ?OrderMaster $order): void
    {
        $error = $intent->last_payment_error ?? null;
        $reason = (string) ($error->message ?? 'Payment failed');
        $code = trim(($error->code ?? '') . ' ' . ($error->decline_code ?? ''));

        Log::info('STRIPE PAYMENT FAILED', ['intent' => $intent->id, 'order_id' => $order->order_id ?? null, 'code' => $code, 'reason' => $reason]);

        try {
            Paymentlog::create([
                'pay_method' => 'Stripe',
                'order_id' => $order->order_id ?? null,
                'received_values' => json_encode(['intent' => $intent->id, 'code' => $code, 'message' => $reason, 'amount' => $intent->amount ?? null]),
                'status' => 'failed',
            ]);
        } catch (Throwable $e) {
            report($e); // logging must not make Stripe retry the webhook
        }

        if (! $order || (int) $order->order_status !== 0) {
            return; // unknown order, or already paid by a later attempt
        }

        $pending = OrderPayment::where('order_id', $order->order_id)->latest('id')->first();
        if ($pending && (int) $pending->payment_status === 0) {
            $pending->update([
                'payment_status' => 2,
                'trans_id' => $intent->id,
                'error_reason' => trim($reason . ($code !== '' ? ' (' . $code . ')' : '')),
            ]);
        }
    }
}
