<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->string('banner_image')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['team_id', 'slug'], 'flash_sales_team_slug_unique');
            $table->index(['team_id', 'is_active', 'starts_at', 'ends_at'], 'flash_sales_active_window_idx');
        });

        Schema::create('flash_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('discount_type', 16)->default('percent'); // percent | fixed
            $table->decimal('discount_value', 12, 2);
            $table->unsignedInteger('max_qty')->nullable();
            $table->unsignedInteger('sold_qty')->default(0);
            $table->timestamps();

            $table->unique(['flash_sale_id', 'product_id'], 'flash_sale_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_items');
        Schema::dropIfExists('flash_sales');
    }
};
