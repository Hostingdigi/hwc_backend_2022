<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns so Stripe and GrabPay can be managed fully from admin > Payment Methods:
 *  - GrabPay client id / secret (test and live). Partner id / secret and merchant id already have columns.
 *  - Stripe webhook signing secrets (test and live).
 */
return new class extends Migration
{
    private const COLUMNS = ['client_id', 'client_secret', 'test_client_id', 'test_client_secret', 'webhook_secret', 'test_webhook_secret'];

    public function up(): void
    {
        Schema::table('paymentmethods', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (! Schema::hasColumn('paymentmethods', $column)) {
                    $table->string($column, 255)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('paymentmethods', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn('paymentmethods', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
