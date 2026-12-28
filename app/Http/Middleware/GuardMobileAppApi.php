<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the old (v1) app addresses that work on a customer or order number: they have no login, so
 * every call is logged (storage/logs/mobile-api-DATE.log) and limited per visitor IP. The /api
 * addresses and their copies at the site root share one count.
 *
 * "mobile.guard:log" only logs: order and payment steps, where a block could lose a payment.
 */
class GuardMobileAppApi
{
    public const PER_MINUTE = 60;
    public const PER_HOUR = 300;

    /** Request fields worth logging. Never passwords, OTPs, addresses or phone numbers. */
    private const ID_FIELDS = ['id', 'customerid', 'customer_id', 'userid', 'user_id', 'orderid', 'order_id', 'productid'];
    private const LOGIN_FIELDS = ['email', 'username', 'cust_email'];

    public function handle(Request $request, Closure $next, string $mode = 'limit'): Response
    {
        $wait = $mode === 'log' ? 0 : $this->secondsToWait((string) $request->ip());

        $response = $wait > 0
            ? response()->json(['response' => 'failed', 'message' => 'Too many requests. Please try again later.'], 429, ['Retry-After' => $wait])
            : $next($request);

        // A log problem (disk full, no permission) must not break the app
        rescue(fn () => $this->log($request, $response, $wait > 0));

        return $response;
    }

    private function secondsToWait(string $ip): int
    {
        $limits = ["mobile-api:minute:{$ip}" => [self::PER_MINUTE, 60], "mobile-api:hour:{$ip}" => [self::PER_HOUR, 3600]];

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }
        foreach ($limits as $key => [, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        return 0;
    }

    private function log(Request $request, Response $response, bool $blocked): void
    {
        $asked = [];
        foreach (self::ID_FIELDS as $field) {
            if ($request->filled($field)) {
                $asked[$field] = $this->text($request->input($field), 40);
            }
        }
        foreach (self::LOGIN_FIELDS as $field) {
            if ($request->filled($field)) {
                $asked[$field] = $this->mask($this->text($request->input($field), 100));
            }
        }

        $body = $response instanceof JsonResponse ? $response->getData(true) : null;

        Log::channel('mobile_api')->log($blocked ? 'warning' : 'info', $blocked ? 'BLOCKED' : 'CALL', [
            'ip' => $request->ip(),
            'address' => $request->method() . ' /' . $request->path(),
            'asked' => $asked,
            'signed_in_customer' => Auth::guard('web')->id(),
            'status' => $response->getStatusCode(),
            'result' => is_array($body) && is_string($body['response'] ?? null) ? $body['response'] : null,
            // Why it failed, e.g. "Invalid Old Password"; success messages say nothing useful
            'message' => is_array($body) && ($body['response'] ?? null) === 'failed' ? $this->text($body['message'] ?? '', 120) : null,
            'device' => $this->text($request->userAgent(), 200),
        ]);
    }

    /** Shortened, and on one line: a line break sent by the visitor could otherwise fake a log line. */
    private function text(mixed $value, int $max): string
    {
        if (!is_scalar($value) && $value !== null) {
            return '(list)';
        }

        return mb_strimwidth(preg_replace('/[[:cntrl:]]+|\\\\+[nr]/', ' ', mb_scrub((string) $value)), 0, $max, '...');
    }

    /** tan.ahkow@example.com => ta***@example.com */
    private function mask(string $value): string
    {
        [$name, $domain] = array_pad(explode('@', $value, 2), 2, null);

        return mb_substr($name, 0, 2) . '***' . ($domain !== null ? '@' . $domain : '');
    }
}
