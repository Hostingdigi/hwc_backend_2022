<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per punchout client visibility (comma separated punchout_clients ids):
 *  - brands.hide_puchout_clients: hide the brand and its products from these clients.
 *  - products.show_for_puchout_clients: still show this product to these clients
 *    when its brand is hidden from them.
 * The columns were first added by hand on some databases, so each is only added when missing.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'brands' => 'hide_puchout_clients',
        'products' => 'show_for_puchout_clients',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->text($column)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->dropColumn($column);
                });
            }
        }
    }
};
