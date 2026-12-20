<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers are looked up by email or username on every login (web and app), on guest checkout
 * and password reset, and in the admin customer search; the admin list also sorts by first or last
 * name. Without indexes each of these scans every customer. Not unique: existing data has
 * duplicate emails and usernames.
 */
return new class extends Migration
{
    private const INDEXES = [
        'customer_master_cust_email_index' => 'cust_email',
        'customer_master_cust_username_index' => 'cust_username',
        'customer_master_cust_firstname_index' => 'cust_firstname',
        'customer_master_cust_lastname_index' => 'cust_lastname',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('customer_master')) {
            return;
        }

        foreach (self::INDEXES as $name => $column) {
            if (!Schema::hasIndex('customer_master', $name)) {
                Schema::table('customer_master', fn (Blueprint $table) => $table->index($column, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            if (Schema::hasTable('customer_master') && Schema::hasIndex('customer_master', $name)) {
                Schema::table('customer_master', fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }
};
