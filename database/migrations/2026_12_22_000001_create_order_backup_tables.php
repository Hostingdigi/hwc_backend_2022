<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting an order in the admin moves it to order_master_backup / order_details_backup (the
 * Archives page). The local schema had neither table, so a delete failed. Created as copies of the
 * order tables; where they already exist (live) this does nothing. Admin\OrderController copies
 * only the columns both tables have, so an older live backup table still works.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['order_master' => 'order_master_backup', 'order_details' => 'order_details_backup'] as $table => $backup) {
            if (!Schema::hasTable($backup)) {
                DB::statement("CREATE TABLE `$backup` LIKE `$table`");
            }
        }
    }

    public function down(): void
    {
        // Archived orders are kept: nothing is dropped.
    }
};
