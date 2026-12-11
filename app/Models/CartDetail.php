<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * One line of a server-side cart (cart_details).
 *
 * Guest lines are keyed by user_token (the session's CSRF token); once the
 * customer signs in, user_id is set to customer_master.cust_id.
 *
 * @property int $detail_id
 * @property int|null $user_id
 * @property string|null $user_token
 * @property int $row_key
 * @property int|null $prod_id
 * @property string|null $prod_name
 * @property string|null $prod_option
 * @property int|null $prod_option_id
 * @property int|null $prod_quantity
 * @property string $prod_unit_price
 * @property string $Weight
 * @property string|null $prod_code
 *
 * @method static Builder<static> forCustomer(int $customerId)
 * @method static Builder<static> forGuestToken(string $token)
 */
class CartDetail extends Model
{
    protected $table = 'cart_details';

    protected $primaryKey = 'detail_id';

    protected $fillable = [
        'user_id',
        'user_token',
        'row_key',
        'prod_id',
        'prod_name',
        'prod_option',
        'prod_option_id',
        'prod_quantity',
        'prod_unit_price',
        'Weight',
        'prod_code',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'row_key' => 'integer',
            'prod_id' => 'integer',
            'prod_option_id' => 'integer',
            'prod_quantity' => 'integer',
            'prod_unit_price' => 'decimal:2',
            'Weight' => 'decimal:3',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'user_id', 'cust_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'prod_id', 'Id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ProductOptions::class, 'prod_option_id', 'Id');
    }

    /** Lines belonging to a signed-in customer. */
    public function scopeForCustomer(Builder $query, int $customerId): void
    {
        $query->where('user_id', $customerId);
    }

    /** Lines added by a guest, keyed by the session's CSRF token. */
    public function scopeForGuestToken(Builder $query, string $token): void
    {
        $query->where('user_token', $token);
    }

    /**
     * Lines for one option of a product. "No option" is stored as NULL by the web
     * and as 0 by the mobile API (v1 and v2), so an empty $optionId matches both;
     * otherwise a lookup on one side misses the other side's line and the same
     * product ends up in the cart twice.
     */
    public function scopeForOption(Builder $query, $optionId): void
    {
        if (empty($optionId)) {
            $query->where(fn (Builder $q) => $q->whereNull('prod_option_id')->orWhere('prod_option_id', 0));
            return;
        }

        $query->where('prod_option_id', $optionId);
    }

    /**
     * Fingerprint of a customer's cart (lines, options, quantities). The web place-order
     * page keeps it, so payment can tell when the cart changed in the meantime, e.g. from the app.
     */
    public static function signature(int $customerId): string
    {
        return md5(static::forCustomer($customerId)->orderBy('detail_id')->get()
            ->map(fn (self $line) => $line->detail_id . ':' . $line->prod_id . ':' . (int) $line->prod_option_id . ':' . $line->prod_quantity)
            ->implode('|'));
    }

    /**
     * Move a guest's cart lines to the customer, keeping one line per product + option.
     *
     * Guest lines and the customer's existing lines are grouped by prod_id + prod_option_id.
     * The oldest line in each group is kept with the summed quantity; the rest are deleted.
     * Only unclaimed guest lines (no user_id) are taken, never another customer's.
     */
    public static function mergeGuestCart(int $customerId): void
    {
        DB::transaction(function () use ($customerId) {
            $lines = static::query()
                ->where('user_id', $customerId)
                ->orderBy('detail_id')
                ->lockForUpdate()
                ->get();

            $groups = $lines->groupBy(fn (self $line) => $line->prod_id . ':' . (int) $line->prod_option_id);

            foreach ($groups as $group) {
                /** @var self $keep */
                $keep = $group->first();
                $keep->user_id = $customerId;
                $keep->prod_quantity = (int) $group->sum('prod_quantity');
                $keep->save(); // no query when nothing changed

                if ($group->count() > 1) {
                    static::whereKey($group->slice(1)->modelKeys())->delete();
                }
            }
        });
    }

    /**
     * Save a guest's session cart (session('cartdata')) to the customer's cart_details.
     *
     * Items are matched by prod_id + prod_option_id (NULL and 0 both mean "no option").
     * A product + option already in the customer's cart gets the session quantity added;
     * anything else is inserted as a new line. Same-product items in the session are combined first.
     *
     * @param  array<int, array{productId?: mixed, qty?: mixed, option_id?: mixed}>  $items
     */
    public static function saveSessionCart(int $customerId, array $items): void
    {
        $qtyByKey = [];
        foreach ($items as $item) {
            $productId = (int) ($item['productId'] ?? 0);
            $qty = (int) ($item['qty'] ?? 0);
            if ($productId <= 0 || $qty <= 0) continue;

            $key = $productId . ':' . (int) ($item['option_id'] ?? 0);
            $qtyByKey[$key] = ($qtyByKey[$key] ?? 0) + $qty;
        }

        if (! $qtyByKey) return;

        DB::transaction(function () use ($customerId, $qtyByKey) {
            // Oldest existing line per product + option.
            $existing = static::forCustomer($customerId)
                ->orderBy('detail_id')
                ->lockForUpdate()
                ->get()
                ->groupBy(fn (self $line) => $line->prod_id . ':' . (int) $line->prod_option_id)
                ->map(fn ($group) => $group->first());

            foreach ($qtyByKey as $key => $qty) {
                if ($line = $existing->get($key)) {
                    $line->prod_quantity += $qty;
                    $line->save();
                    continue;
                }

                [$productId, $optionId] = array_map('intval', explode(':', $key));

                static::create([
                    'user_id' => $customerId,
                    'prod_id' => $productId,
                    'prod_option_id' => $optionId ?: null, // same as CartController::addtocart
                    'prod_quantity' => $qty,
                ]);
            }
        });
    }
}
