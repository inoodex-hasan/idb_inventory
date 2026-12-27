<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (!Schema::hasColumn('coupons', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('used_count');
            }
            if (!Schema::hasColumn('coupons', 'per_customer_limit')) {
                $table->unsignedInteger('per_customer_limit')->nullable()->after('max_uses');
            }
            if (!Schema::hasColumn('coupons', 'first_order_only')) {
                $table->boolean('first_order_only')->default(false)->after('per_customer_limit');
            }
            if (!Schema::hasColumn('coupons', 'free_shipping')) {
                $table->boolean('free_shipping')->default(false)->after('first_order_only');
            }
            if (!Schema::hasColumn('coupons', 'applicable_product_ids')) {
                $table->json('applicable_product_ids')->nullable()->after('free_shipping');
            }
            if (!Schema::hasColumn('coupons', 'applicable_category_ids')) {
                $table->json('applicable_category_ids')->nullable()->after('applicable_product_ids');
            }
            if (!Schema::hasColumn('coupons', 'applicable_brand_ids')) {
                $table->json('applicable_brand_ids')->nullable()->after('applicable_category_ids');
            }
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_orders', 'coupon_code')) {
                $table->string('coupon_code', 50)->nullable()->after('discount_amount');
                $table->index(['team_id', 'coupon_code'], 'sales_orders_team_coupon_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (Schema::hasColumn('sales_orders', 'coupon_code')) {
                $table->dropIndex('sales_orders_team_coupon_idx');
                $table->dropColumn('coupon_code');
            }
        });

        Schema::table('coupons', function (Blueprint $table) {
            $cols = array_filter([
                'starts_at',
                'per_customer_limit',
                'first_order_only',
                'free_shipping',
                'applicable_product_ids',
                'applicable_category_ids',
                'applicable_brand_ids',
            ], fn ($c) => Schema::hasColumn('coupons', $c));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
