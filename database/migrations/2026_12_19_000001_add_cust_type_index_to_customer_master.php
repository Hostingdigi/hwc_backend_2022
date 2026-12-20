<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * customer_master.cust_type is the customer's group (groups.Id). The admin customer groups page
 * counts customers per group and the customer list filters by group: without an index both
 * scan every customer.
 */
return new class extends Migration
{
    private const INDEX = 'customer_master_cust_type_index';

    public function up(): void
    {
        if (!Schema::hasTable('customer_master') || Schema::hasIndex('customer_master', self::INDEX)) {
            return;
        }

        Schema::table('customer_master', function (Blueprint $table) {
            $table->index('cust_type', self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('customer_master') && Schema::hasIndex('customer_master', self::INDEX)) {
            Schema::table('customer_master', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }
};
