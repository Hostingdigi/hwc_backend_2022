<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Customer password reset links backed by Laravel's password broker.
 *
 * The old link was /resetpassword/{base64(email)} and the form posted the
 * customer id, so anyone could reset any customer's password. Links now carry
 * a random single-use token (stored hashed in password_resets, valid for
 * auth.passwords.customers.expire minutes).
 */
class PasswordResets
{
    /** Reset emails per customer per hour */
    public const MAX_PER_HOUR = 3;

    /**
     * Counts one reset email for this customer: 0 = go ahead, otherwise the minutes to wait.
     *
     * This replaced customer_master.password_reset_count, which only went down after a successful
     * reset: a customer who asked 3 times without finishing was locked out for good.
     */
    public static function minutesToWait(Customer $customer): int
    {
        $key = self::limitKey($customer);
        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            return max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
        }
        RateLimiter::hit($key, 3600);

        return 0;
    }

    private static function limitKey(Customer $customer): string
    {
        return 'password-reset-email:' . $customer->cust_id;
    }

    /** $baseUrl: for queued jobs, where url() is APP_URL; otherwise the address of the current request. */
    public static function linkFor(Customer $customer, ?string $baseUrl = null): string
    {
        $token = Password::broker('customers')->createToken($customer);

        return rtrim($baseUrl ?? url('/'), '/') . '/resetpassword/' . $token . '?email=' . urlencode($customer->cust_email);
    }

    /**
     * The {resetpasswordlink} part of the email: the link and how long it works. Added here, not in the
     * email template, so it always matches auth.passwords.customers.expire.
     */
    public static function linkHtml(Customer $customer, ?string $baseUrl = null): string
    {
        return '<a href="' . e(self::linkFor($customer, $baseUrl)) . '">Reset Password</a>'
            . '<br><br>This link expires in ' . config('auth.passwords.customers.expire') . ' minutes and can be used only once.'
            . ' If you requested more than one link, please use the latest one.';
    }

    /** False when the link has expired, was already used or replaced by a newer one, or is not genuine. */
    public static function isValid(string $email, string $token): bool
    {
        $customer = $email === '' ? null : Customer::where('cust_email', $email)->first();

        return $customer !== null && Password::broker('customers')->tokenExists($customer, $token);
    }

    /**
     * Sets the new password if the token is valid for that email. Returns false otherwise.
     */
    public static function reset(string $email, string $token, string $newPassword): bool
    {
        $broker = Password::broker('customers');
        $customer = Customer::where('cust_email', $email)->first();

        if (!$customer || !$broker->tokenExists($customer, $token)) {
            return false;
        }

        $customer->forceFill(['cust_password' => bcrypt($newPassword)])->save();
        RateLimiter::clear(self::limitKey($customer));
        $broker->deleteToken($customer);

        return true;
    }
}
