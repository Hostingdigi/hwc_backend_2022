<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Role & Rights form lists the modules table: groups (parent_id 0) and their modules, each with
 * its actions in "rights". The local schema had no rights column and no rows. Live has both, so
 * there this changes nothing; a fresh database gets the live rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('modules', 'rights')) {
            Schema::table('modules', function (Blueprint $table) {
                $table->string('rights', 255)->nullable()->after('parent_id');
            });
        }

        if (DB::table('modules')->exists()) {
            return;
        }

        // [id, module_name, parent_id, rights], as on live (2026-12-20)
        $rows = [
            [1, 'Content & Masthead', 0, null],
            [2, 'Manage Customer', 0, null],
            [3, 'Manage Products', 0, null],
            [4, 'Sales Order', 0, null],
            [5, 'Subscriber', 0, null],
            [6, 'Settings', 0, null],
            [7, 'Page Content', 1, 'Add,Edit,Delete,Status,Bulk Action'],
            [8, 'Masthead Images', 1, 'Add,Edit,Delete,Status,Bulk Action'],
            [9, 'Home Banners', 1, 'Add,Edit,Delete,Status,Bulk Action'],
            [10, 'Advertisement Banners', 1, 'Add,Edit,Delete,Status,Bulk Action'],
            [11, 'Announcements', 1, 'Add,Edit,Delete,Status,Bulk Action'],
            [12, 'Email Template', 1, 'Add,Edit,Delete,Status'],
            [13, 'SMS Template', 1, 'Add,Edit,Delete,Status'],
            [14, 'Social Media Configuration', 1, 'Add,Edit,Delete,Status'],
            [15, 'Customer Group', 2, 'Add,Edit,Delete,Status'],
            [16, 'Customer', 2, 'Add,Edit,Delete,Status'],
            [17, 'Coupon Code', 2, 'Add,Edit,Delete,Status'],
            [18, 'Category', 3, 'Add,Edit,Delete,Status,Bulk Action'],
            [19, 'Brands', 3, 'Add,Edit,Delete,Status,Bulk Action'],
            [20, 'Products', 3, 'Add,Edit,Delete,Status,Bulk Action,Quantity Update,Group Price,Product Options,Images,Export CSV'],
            [21, 'Online Order', 4, 'View,Edit,Delete,Bulk Action,Export CSV'],
            [22, 'Request for Quote', 4, 'View,Delete'],
            [23, 'Archives (Deleted Order)', 4, 'View'],
            [35, 'Pending Orders / Quotation', 4, 'View,Edit,Delete,Bulk Action,Export CSV'],
            [24, 'Subscriber', 5, 'Add,Edit,Delete,Status'],
            [25, 'Site Configuration', 6, 'View'],
            [26, 'Payment Configuration', 6, 'Edit'],
            [27, 'Payment Methods', 6, 'Add,Edit,Delete,Status'],
            [28, 'Delivery Types', 6, 'Add,Edit,Delete,Status'],
            [29, 'Shipping Countries', 6, 'Add,Edit,Delete,Status'],
            [30, 'Local Shipping Methods', 6, 'Add,Edit,Delete,Status'],
            [31, 'International Shipping Methods', 6, 'Add,Edit,Delete,Status'],
            [32, 'Role & Rights', 6, 'Add,Edit,Delete'],
            [33, 'Manage Admin', 6, 'Add,Edit,Delete,Status'],
            [34, 'Change Password', 6, 'Edit'],
        ];

        DB::table('modules')->insert(array_map(fn ($row) => [
            'id' => $row[0],
            'module_name' => $row[1],
            'parent_id' => $row[2],
            'rights' => $row[3],
            'action_count' => $row[3] === null ? 0 : count(explode(',', $row[3])),
        ], $rows));
    }

    public function down(): void
    {
        // Keeps the column and rows: live had them before this migration
    }
};
