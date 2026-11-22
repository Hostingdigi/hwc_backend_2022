<?php

namespace App\Services\Payments;

use App\Models\OrderMaster;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GrabPay one-time charge (web): init the charge (HMAC-signed), send the customer to GrabID to
 * approve, exchange the returned code for a token (PKCE), then complete the charge (POP-signed).
 *
 * Managed in admin > Payment Methods > GrabPay (Id 5): Payment Mode picks test (Grab's staging API)
 * or live, and the row holds both sets of keys (see columns()). PAYMENT_MODE in .env overrides the
 * mode; GRABPAY_{TEST,LIVE}_* in .env are used only for fields left empty in the admin.
 * The API address is fixed per mode (config/services.php "grabpay"), so test keys never hit the
 * live API and the other way round.
 */
class GrabPayCheckout
{
    public const PAYMENT_METHOD_ID = GatewayCredentials::GRABPAY;

    /**
     * paymentmethods columns per mode. Live falls back to the legacy columns the old admin form used
     * (their names do not match their content), so the current live row keeps working unchanged.
     *
     * @return array<string, array{0: string, 1?: string}> credential => [column, legacy column]
     */
    public static function columns(bool $live): array
    {
        return $live
            ? [
                'partner_id' => ['partner_id', 'test_api_key'],
                'partner_secret' => ['partner_secret', 'api_key'],
                'client_id' => ['client_id', 'test_api_signature'],
                'client_secret' => ['client_secret', 'api_signature'],
                'merchant_id' => ['merchant_id'],
            ]
            : [
                'partner_id' => ['test_partner_id'],
                'partner_secret' => ['test_partner_secret'],
                'client_id' => ['test_client_id'],
                'client_secret' => ['test_client_secret'],
                'merchant_id' => ['test_merchant_id'],
            ];
    }

    public static function isLive(): bool
    {
        return GatewayCredentials::modeFor(GatewayCredentials::GRABPAY) === GatewayCredentials::LIVE;
    }

    /** @return array{url: string, partner_id: string, partner_secret: string, client_id: string, client_secret: string, merchant_id: string} */
    public function credentials(): array
    {
        $live = self::isLive();
        $env = config('services.grabpay.' . ($live ? 'live' : 'test'), []);
        $row = GatewayCredentials::row(self::PAYMENT_METHOD_ID);

        $creds = ['url' => rtrim((string) ($env['url'] ?? ''), '/')];
        foreach (self::columns($live) as $key => $columns) {
            $value = '';
            foreach ($columns as $column) {
                $value = trim((string) ($row?->{$column} ?? ''));
                if ($value !== '') break;
            }
            $creds[$key] = $value !== '' ? $value : trim((string) ($env[$key] ?? ''));
        }

        return $creds;
    }

    /** All credentials present for the current mode (GrabPay is hidden at checkout otherwise). */
    public function isConfigured(): bool
    {
        return ! in_array('', $this->credentials(), true);
    }

    /** One transaction id per attempt: Grab refuses a reused partnerTxID (the order is reused on retry). */
    public static function newPartnerTxId(OrderMaster $order): string
    {
        return 'ORD_' . $order->order_id . '_' . time();
    }

    /**
     * Step 1: charge/init for the order's stored total. Returns the "request" token for the authorize URL.
     */
    public function initCharge(OrderMaster $order, string $partnerTxId): string
    {
        $c = $this->credentials();
        $path = '/grabpay/partner/v2/charge/init';
        $body = json_encode([
            'partnerTxID' => $partnerTxId,
            'partnerGroupTxID' => $partnerTxId,
            'amount' => (int) round((float) str_replace(',', '', (string) $order->payable_amount) * 100),
            'currency' => 'SGD',
            'merchantID' => $c['merchant_id'],
            'description' => 'HardwareCity order ' . $order->order_id,
        ]);
        $date = gmdate('D, d M Y H:i:s \G\M\T');

        // HMAC: POST \n content-type \n date \n path \n base64(sha256(body)) \n, signed with the partner secret.
        $toSign = "POST\napplication/json\n{$date}\n{$path}\n" . base64_encode(hash('sha256', $body, true)) . "\n";
        $signature = base64_encode(hash_hmac('sha256', $toSign, $c['partner_secret'], true));

        $response = Http::withHeaders([
            'Authorization' => $c['partner_id'] . ':' . $signature,
            'Date' => $date,
        ])->withBody($body, 'application/json')->timeout(30)->post($c['url'] . $path);

        $request = (string) $response->json('request');
        if (! $response->successful() || $request === '') {
            throw new RuntimeException('GrabPay charge/init failed: HTTP ' . $response->status() . ' ' . $response->body());
        }

        return $request;
    }

    /** Step 2: the GrabID page where the customer approves the payment (PKCE S256). */
    public function authorizeUrl(string $request, string $redirectUri, string $codeVerifier, string $state): string
    {
        $c = $this->credentials();

        return $c['url'] . '/grabid/v1/oauth2/authorize?' . http_build_query([
            'acr_values' => 'consent_ctx:countryCode=SG,currency=SGD',
            'client_id' => $c['client_id'],
            'code_challenge' => self::base64Url(hash('sha256', $codeVerifier, true)),
            'code_challenge_method' => 'S256',
            'nonce' => bin2hex(random_bytes(16)),
            'request' => $request,
            'response_type' => 'code',
            'scope' => 'payment.one_time_charge',
            'state' => $state,
            'redirect_uri' => $redirectUri,
        ]);
    }

    /** Step 3: the code from GrabID -> access token. */
    public function exchangeCode(string $code, string $codeVerifier, string $redirectUri): string
    {
        $c = $this->credentials();
        $response = Http::asJson()->timeout(30)->post($c['url'] . '/grabid/v1/oauth2/token', [
            'code' => $code,
            'client_id' => $c['client_id'],
            'client_secret' => $c['client_secret'],
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ]);

        $token = (string) $response->json('access_token');
        if (! $response->successful() || $token === '') {
            throw new RuntimeException('GrabPay token exchange failed: HTTP ' . $response->status());
        }

        return $token;
    }

    /**
     * Step 4: charge/complete. Returns Grab's transaction id when the charge succeeded, null otherwise.
     *
     * @return array{paid: bool, tx_id: ?string, status: string, body: array}
     */
    public function completeCharge(string $accessToken, string $partnerTxId): array
    {
        $c = $this->credentials();
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $accessToken,
            'X-GID-AUX-POP' => $this->popSignature($c['client_secret'], $accessToken),
            'Date' => gmdate('D, d M Y H:i:s \G\M\T'),
        ])->asJson()->timeout(30)->post($c['url'] . '/grabpay/partner/v2/charge/complete', ['partnerTxID' => $partnerTxId]);

        $body = $response->json() ?? [];
        $status = strtolower((string) ($body['status'] ?? ''));

        return [
            'paid' => $response->successful() && $status === 'success',
            'tx_id' => $body['txID'] ?? null,
            'status' => $status !== '' ? $status : 'http ' . $response->status(),
            'body' => $body,
        ];
    }

    /** X-GID-AUX-POP: base64url(json{time_since_epoch, sig: base64url(hmac_sha256(time . token, client secret))}). */
    private function popSignature(string $clientSecret, string $accessToken): string
    {
        $time = time();
        $sig = self::base64Url(hash_hmac('sha256', $time . $accessToken, $clientSecret, true));

        return self::base64Url(json_encode(['time_since_epoch' => $time, 'sig' => $sig]));
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
