<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Questions customers send from the product page (Q&A form), kept so the
     * admin can still see them if the notification email is not delivered.
     */
    public function up(): void
    {
        Schema::create('product_enquiries', function (Blueprint $table) {
            $table->id();
            // Plain indexed ints matching products.Id / customer_master.cust_id (signed int);
            // no foreign keys, so deleting a product or customer keeps its enquiries.
            $table->integer('product_id')->nullable()->index();
            $table->integer('user_id')->nullable()->index(); // customer_master.cust_id, null for guests
            $table->string('name');
            $table->string('email');
            $table->text('notes');
            $table->unsignedTinyInteger('status')->default(1)->index(); // 0 = new, 1 = attended
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_enquiries');
    }
};
