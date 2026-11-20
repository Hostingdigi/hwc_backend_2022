<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\OrderMaster;
use App\Models\Paymentlog;
use App\Services\OrderPayments;
use App\Services\PaymentVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * GET|POST /atomecallback: Atome's server tells us a payment changed (the callbackUrl sent with every
 * Atome payment). Confirms orders even when the customer closes the tab before returning to the site.
 *
 * The body is never trusted: it only says which payment to look at. The status and amount are then
 * asked from Atome with our API keys (PaymentVerifier), exactly like the return page, before the
 * order is marked paid. A forged callback can therefore not mark anything paid.
 *
 * Answers: 200 when handled (paid, not paid yet, unknown order); 503 when Atome could not be asked,
 * so Atome retries later.
 */
class AtomeCallbackController extends Controller
{
    public function __invoke(Request $request, PaymentVerifier $verifier, OrderPayments $payments): JsonResponse
    {
        $reference = trim((string) ($request->input('referenceId') ?? $request->input('merchantReferenceId') ?? ''));

        // Our references: "{order_id}" (app orders) or "{order_id}-{time}" (one web attempt).
        if (! preg_match('/^(\d+)(-\d+)?$/', $reference, $m)) {
            return response()->json(['received' => true]);
        }

        $order = OrderMaster::where('order_id', (int) $m[1])->first();

        // Audit trail; logging must never stop the callback from being handled.
        try {
            Paymentlog::create([
                'pay_method' => 'Atome',
                'order_id' => $order->order_id ?? null,
                'received_values' => json_encode($request->all()),
                'status' => 'callback',
            ]);
        } catch (\Throwable $e) {
            Log::info('ATOME CALLBACK RECEIVED', ['reference' => $reference, 'body' => $request->all(), 'paymentlog_error' => $e->getMessage()]);
        }

        if (! $order) {
            Log::warning('ATOME CALLBACK: unknown order', ['reference' => $reference]);
            return response()->json(['received' => true]);
        }

        if ((int) $order->order_status !== 0) {
            return response()->json(['received' => true]); // already paid (e.g. the customer came back first)
        }

        $result = $verifier->verifyAtomeReference($order, $reference);

        if ($result['verified']) {
            $payments->markPaid($order, (string) $result['transaction_id']); // idempotent
            Log::info('ATOME CALLBACK: order paid', ['order_id' => $order->order_id, 'reference' => $reference]);

            return response()->json(['received' => true]);
        }

        if (str_starts_with($result['reason'], 'gateway check error')) {
            Log::error('ATOME CALLBACK: could not check with Atome', ['order_id' => $order->order_id, 'reason' => $result['reason']]);
            return response()->json(['message' => 'Try again later.'], 503);
        }

        // Not paid (yet), cancelled, or amount mismatch: nothing to do; the reason is logged.
        Log::info('ATOME CALLBACK: not marked paid', ['order_id' => $order->order_id, 'reference' => $reference, 'reason' => $result['reason']]);

        return response()->json(['received' => true]);
    }
}
