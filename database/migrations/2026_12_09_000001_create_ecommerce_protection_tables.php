<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->index();
            $table->string('phone', 30)->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('blocked_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('incomplete_checkouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->index();
            $table->string('session_key', 100)->nullable()->index();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 30)->nullable()->index();
            $table->string('customer_email')->nullable();
            $table->json('shipping_address')->nullable();
            $table->json('items')->nullable();
            $table->decimal('cart_total', 12, 2)->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('converted_order_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incomplete_checkouts');
        Schema::dropIfExists('blocked_customers');
    }
};
