<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Punchout clients: one row per buying organization, identified by the cXML
 * Header/From/Credential (domain + Identity, e.g. DUNS 987654321).
 * BuyerCookie is not used for this: it changes on every punchout session.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('punchout_clients')) {
            Schema::create('punchout_clients', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('credential_domain', 50);   // From/Credential@domain: DUNS, NetworkID, ...
                $table->string('identity', 191);          // From/Credential/Identity
                $table->string('shared_secret')->nullable();
                $table->string('user_agent')->nullable(); // e.g. "Coupa Procurement 1.0"
                $table->tinyInteger('status')->default(1);
                $table->timestamps();

                $table->unique(['credential_domain', 'identity']);
            });
        }

        if (! Schema::hasColumn('punchout_sessions', 'punchout_client_id')) {
            Schema::table('punchout_sessions', function (Blueprint $table) {
                $table->unsignedBigInteger('punchout_client_id')->nullable()->after('id');
                $table->index('punchout_client_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('punchout_sessions', 'punchout_client_id')) {
            Schema::table('punchout_sessions', function (Blueprint $table) {
                $table->dropIndex(['punchout_client_id']);
                $table->dropColumn('punchout_client_id');
            });
        }

        Schema::dropIfExists('punchout_clients');
    }
};
