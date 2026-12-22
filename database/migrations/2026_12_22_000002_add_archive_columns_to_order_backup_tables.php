<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Archives page (deleted orders) reads order_master_backup / order_details_backup like the order
 * tables. The live backup tables may be older than the order tables, so the columns they miss are
 * added (nullable: archived rows keep NULL). archived_at / archived_by record when and by whom an
 * order was deleted; rows archived before this have NULL there (the time is in the log).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['order_master' => 'order_master_backup', 'order_details' => 'order_details_backup'] as $table => $backup) {
            if (!Schema::hasTable($backup)) {
                DB::statement("CREATE TABLE `$backup` LIKE `$table`");
            }
            $have = array_flip(Schema::getColumnListing($backup));
            foreach (DB::select("SHOW COLUMNS FROM `$table`") as $column) {
                if (!isset($have[$column->Field])) {
                    DB::statement("ALTER TABLE `$backup` ADD COLUMN `{$column->Field}` {$column->Type} NULL");
                }
            }
        }

        if (!Schema::hasColumn('order_master_backup', 'archived_at')) {
            // added without a default first, so the rows already archived keep NULL, then defaulted to the time of the delete
            DB::statement('ALTER TABLE `order_master_backup` ADD COLUMN `archived_at` DATETIME NULL');
            DB::statement('ALTER TABLE `order_master_backup` MODIFY `archived_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP');
        }
        if (!Schema::hasColumn('order_master_backup', 'archived_by')) {
            DB::statement('ALTER TABLE `order_master_backup` ADD COLUMN `archived_by` INT NULL');
        }
    }

    public function down(): void
    {
        // Archived orders and when / by whom they were deleted are kept: nothing is dropped.
    }
};
