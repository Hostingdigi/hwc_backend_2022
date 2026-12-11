<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The original mobile API stays at /api and is no longer being retired, so its
 * per-day call counts (legacy_api_hits) are not kept any more.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('legacy_api_hits');
    }

    public function down(): void
    {
        if (!Schema::hasTable('legacy_api_hits')) {
            Schema::create('legacy_api_hits', function (Blueprint $table) {
                $table->id();
                $table->date('day');
                $table->string('path', 191);
                $table->unsignedInteger('hits')->default(0);
                $table->timestamp('last_seen_at')->nullable();
                $table->unique(['day', 'path']);
            });
        }
    }
};
