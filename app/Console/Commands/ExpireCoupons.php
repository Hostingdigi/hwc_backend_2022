<?php

namespace App\Console\Commands;

use App\Models\Couponcode;
use Illuminate\Console\Command;

/**
 * php artisan coupons:expire [--dry-run]
 *
 * Marks active coupons whose validity date has passed as expired (status 2). Checkout already
 * refuses them by date; this makes the admin list show them as expired. Runs daily from the
 * scheduler (routes/console.php). Inactive and deleted coupons are left as they are.
 */
class ExpireCoupons extends Command
{
    protected $signature = 'coupons:expire {--dry-run : List the coupons that would expire without changing them}';

    protected $description = 'Mark active coupons past their validity date as expired';

    public function handle(): int
    {
        $due = Couponcode::dueToExpire()->orderBy('validity')->get(['id', 'coupon_code', 'validity']);

        if ($due->isEmpty()) {
            $this->info('No coupons to expire.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Code', 'Valid until'], $due->map(fn ($coupon) => [$coupon->id, $coupon->coupon_code, substr((string) $coupon->validity, 0, 10)]));

        if ($this->option('dry-run')) {
            $this->info($due->count() . ' coupon(s) would be expired (dry run, nothing changed).');

            return self::SUCCESS;
        }

        // Same condition again in the update, so a coupon re-activated meanwhile is not touched
        $expired = Couponcode::dueToExpire()->whereIn('id', $due->pluck('id'))->update(['status' => Couponcode::EXPIRED, 'updated_at' => now()]);

        $this->info($expired . ' coupon(s) expired.');

        return self::SUCCESS;
    }
}
