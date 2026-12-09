<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'gallery_images')) {
                $table->json('gallery_images')->nullable()->after('image');
            }
            if (!Schema::hasColumn('products', 'specifications')) {
                $table->json('specifications')->nullable()->after('short_description');
            }
            if (!Schema::hasColumn('products', 'features')) {
                $table->json('features')->nullable()->after('specifications');
            }
            if (!Schema::hasColumn('products', 'offer_percent')) {
                $table->decimal('offer_percent', 5, 2)->default(0)->after('unit_price');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['gallery_images', 'specifications', 'features', 'offer_percent']);
        });
    }
};
