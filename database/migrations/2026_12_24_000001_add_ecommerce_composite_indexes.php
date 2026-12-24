<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blocked_customers')) {
            Schema::table('blocked_customers', function (Blueprint $table) {
                $table->index(['team_id', 'is_active', 'phone'], 'idx_blocked_team_active_phone');
                $table->index(['team_id', 'is_active', 'ip_address'], 'idx_blocked_team_active_ip');
            });
        }

        if (Schema::hasTable('incomplete_checkouts')) {
            Schema::table('incomplete_checkouts', function (Blueprint $table) {
                $table->index(['team_id', 'customer_phone', 'status'], 'idx_incomplete_team_phone_status');
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'is_published')) {
            Schema::table('products', function (Blueprint $table) {
                $table->index(['team_id', 'is_active', 'is_published', 'deleted_at'], 'idx_products_storefront_listing');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('blocked_customers')) {
            Schema::table('blocked_customers', function (Blueprint $table) {
                $table->dropIndex('idx_blocked_team_active_phone');
                $table->dropIndex('idx_blocked_team_active_ip');
            });
        }

        if (Schema::hasTable('incomplete_checkouts')) {
            Schema::table('incomplete_checkouts', function (Blueprint $table) {
                $table->dropIndex('idx_incomplete_team_phone_status');
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'is_published')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex('idx_products_storefront_listing');
            });
        }
    }
};
