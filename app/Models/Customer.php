<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

/**
 * Storefront / mobile-app customer. Also the user model of the "web" auth guard
 * (config/auth.php); the legacy column names are mapped below.
 *
 * cust_status: 1 active, 0 in-active (also guest-checkout records and accounts closed in the app),
 * 2 deleted from the admin (the row is kept so orders keep their customer). Only 1 can log in.
 *
 * @property-read string $full_name
 */
class Customer extends Authenticatable
{
    use HasApiTokens, HasFactory;

    public $table = 'customer_master';

    // Safe to set: no existing code calls Customer::find() or reads $customer->id.
    // Needed so Eloquent saves (e.g. password rehash on login) target cust_id.
    protected $primaryKey = 'cust_id';

    protected $hidden = ['cust_password'];

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    /** Statuses an admin can choose (DELETED only comes from Delete) */
    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    /**
     * For a failed login: the message for an account that is not active (0) or deleted (2) but whose
     * password matches, so the customer knows why. Null when no such account matches, so wrong
     * passwords keep the generic message and strangers cannot learn which accounts exist.
     * Used by the website login, the app v1 login and the app v2 login.
     */
    public static function blockedLoginMessage(?string $login, ?string $password): ?string
    {
        if ((string) $login === '' || (string) $password === '') {
            return null;
        }

        $candidates = static::query()
            ->where(fn (Builder $q) => $q->where('cust_username', $login)->orWhere('cust_email', $login))
            ->where(fn (Builder $q) => $q->where('cust_status', '!=', self::ACTIVE)->orWhereNull('cust_status'))
            ->whereNotNull('cust_password')->where('cust_password', '!=', '')
            ->limit(5)
            ->get(['cust_id', 'cust_status', 'cust_password']);

        foreach ($candidates as $customer) {
            try {
                $matches = Hash::check($password, $customer->cust_password);
            } catch (\RuntimeException $e) {
                $matches = false; // an old record whose password is not a bcrypt hash
            }
            if ($matches) {
                return (int) $customer->cust_status === self::DELETED ? __('messages.account_deleted') : __('messages.account_inactive');
            }
        }

        return null;
    }

    public function scopeNotDeleted(Builder $query): Builder
    {
        // cust_status is nullable: != alone would also drop NULL rows
        return $query->where(fn (Builder $q) => $q->where('cust_status', '!=', self::DELETED)->orWhereNull('cust_status'));
    }

    public function getAuthIdentifierName()
    {
        return 'cust_id';
    }

    public function getAuthPasswordName()
    {
        return 'cust_password';
    }

    public function getAuthPassword()
    {
        return $this->cust_password;
    }

    // customer_master has no remember_token column
    public function getRememberTokenName()
    {
        return '';
    }

    /**
     * "First Last", e.g. $customer->full_name. Skips a missing first or last name.
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim(
            trim((string) $this->cust_firstname) . ' ' . trim((string) $this->cust_lastname)
        ));
    }

    // Password resets (App\Services\PasswordResets) key tokens by this address
    public function getEmailForPasswordReset()
    {
        return $this->cust_email;
    }

    public function orders(): HasMany
    {
        return $this->hasMany(OrderMaster::class, 'user_id', 'cust_id');
    }

    public function cartDetails(): HasMany
    {
        return $this->hasMany(CartDetail::class, 'user_id', 'cust_id');
    }

    /**
     * Limits an order_master query to the quotations this customer may see: their own, plus, for a
     * group admin, those of the active customers with the same cust_type (their group).
     * Uses a subquery, not a list of ids: a group can have tens of thousands of members, which
     * overflows MySQL's placeholder limit as a whereIn list.
     */
    public function limitToVisibleQuotations(Builder $orders): Builder
    {
        return $orders->where(function (Builder $q) {
            $q->where('user_id', $this->cust_id);

            if ((int) $this->group_admin === 1) {
                $q->orWhereIn('user_id', static::query()->select('cust_id')
                    ->where('cust_type', $this->cust_type)
                    ->where('cust_status', 1));
            }
        });
    }

    /** True when the quotation belongs to an active member of this group admin's group (not to the admin). */
    public function isGroupAdminOf(OrderMaster $order): bool
    {
        return (int) $this->group_admin === 1
            && (int) $order->user_id !== (int) $this->cust_id
            && static::where('cust_id', $order->user_id)
                ->where('cust_type', $this->cust_type)
                ->where('cust_status', 1)
                ->exists();
    }

    public function favouriteProducts(): HasMany
    {
        return $this->hasMany(FavouriteProducts::class, 'cust_id', 'cust_id');
    }
}
