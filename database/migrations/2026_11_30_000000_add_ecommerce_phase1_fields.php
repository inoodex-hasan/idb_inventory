<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Phase 1 — E-Commerce schema additions (see ECOMMERCE_INTEGRATION_PLAN.md §2 / §6.1).
     *
     * products: slug, is_published, short_description, featured, description -> longText
     * product_variants: image
     * sales_orders: channel, shipping_address, payment_gateway, gateway_transaction_id, order_tracking_code
     * site_settings: ecommerce_warehouse_id key (default fulfillment warehouse)
     */
    public function up(): void
    {
        // --- Product e-commerce fields ---
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'slug')) {
                $table->string('slug')->nullable()->after('name');
                $table->unique(['team_id', 'slug']);
            }
            if (!Schema::hasColumn('products', 'short_description')) {
                $table->text('short_description')->nullable()->after('description');
            }
            if (!Schema::hasColumn('products', 'is_published')) {
                $table->boolean('is_published')->default(false)->after('is_active');
            }
            if (!Schema::hasColumn('products', 'featured')) {
                $table->boolean('featured')->default(false)->after('is_published');
            }
        });

        // Plan requires description as longText (was nullable text).
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'description')) {
                $table->longText('description')->nullable()->change();
            }
        });

        // Backfill slugs for existing products (per-team unique, with numeric suffixes).
        $products = DB::table('products')
            ->whereNull('slug')
            ->orderBy('id')
            ->get(['id', 'team_id', 'name']);

        foreach ($products as $product) {
            $base = Str::slug((string) $product->name);
            if ($base === '') {
                $base = 'product-' . $product->id;
            }

            $slug = $base;
            $suffix = 2;

            while ($this->slugExists($product->team_id, $slug)) {
                $slug = $base . '-' . $suffix++;
            }

            DB::table('products')->where('id', $product->id)->update(['slug' => $slug]);
        }

        // --- Per-variant image (WebP path stored by ImageService) ---
        Schema::table('product_variants', function (Blueprint $table) {
            if (!Schema::hasColumn('product_variants', 'image')) {
                $table->string('image')->nullable()->after('barcode');
            }
        });

        // --- Sales channel & online order fields ---
        Schema::table('sales_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_orders', 'channel')) {
                $table->enum('channel', ['pos', 'manual', 'ecommerce'])->default('manual')->after('status');
            }
            if (!Schema::hasColumn('sales_orders', 'shipping_address')) {
                $table->json('shipping_address')->nullable()->after('shipping_cost');
            }
            if (!Schema::hasColumn('sales_orders', 'payment_gateway')) {
                $table->enum('payment_gateway', ['cod', 'sslcommerz', 'bkash', 'card'])->nullable()->after('payment_status');
            }
            if (!Schema::hasColumn('sales_orders', 'gateway_transaction_id')) {
                $table->string('gateway_transaction_id')->nullable()->after('payment_gateway');
            }
            if (!Schema::hasColumn('sales_orders', 'order_tracking_code')) {
                $table->string('order_tracking_code')->nullable()->unique()->after('gateway_transaction_id');
            }
        });

        // --- Default online fulfillment warehouse setting ---
        DB::table('site_settings')->insertOrIgnore([
            'key' => 'ecommerce_warehouse_id',
            'value' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (Schema::hasColumn('sales_orders', 'order_tracking_code')) {
                $table->dropUnique(['order_tracking_code']);
                $table->dropColumn('order_tracking_code');
            }
            if (Schema::hasColumn('sales_orders', 'gateway_transaction_id')) {
                $table->dropColumn('gateway_transaction_id');
            }
            if (Schema::hasColumn('sales_orders', 'payment_gateway')) {
                $table->dropColumn('payment_gateway');
            }
            if (Schema::hasColumn('sales_orders', 'shipping_address')) {
                $table->dropColumn('shipping_address');
            }
            if (Schema::hasColumn('sales_orders', 'channel')) {
                $table->dropColumn('channel');
            }
        });

        Schema::table('product_variants', function (Blueprint $table) {
            if (Schema::hasColumn('product_variants', 'image')) {
                $table->dropColumn('image');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'slug')) {
                $table->dropUnique(['team_id', 'slug']);
                $table->dropColumn('slug');
            }
            if (Schema::hasColumn('products', 'short_description')) {
                $table->dropColumn('short_description');
            }
            if (Schema::hasColumn('products', 'is_published')) {
                $table->dropColumn('is_published');
            }
            if (Schema::hasColumn('products', 'featured')) {
                $table->dropColumn('featured');
            }
            if (Schema::hasColumn('products', 'description')) {
                $table->text('description')->nullable()->change();
            }
        });

        DB::table('site_settings')->where('key', 'ecommerce_warehouse_id')->delete();
    }

    /**
     * Check slug uniqueness within a team (or globally when the team is unknown).
     * Excludes all global scopes so soft-deleted rows still count towards uniqueness
     * (the unique index includes them).
     */
    private function slugExists($teamId, string $slug): bool
    {
        $query = DB::table('products')->where('slug', $slug);

        if ($teamId !== null) {
            $query->where('team_id', $teamId);
        } else {
            $query->whereNull('team_id');
        }

        return $query->exists();
    }
};
