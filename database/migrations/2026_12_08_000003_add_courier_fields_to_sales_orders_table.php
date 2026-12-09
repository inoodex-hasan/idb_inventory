<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_orders', 'courier_provider')) {
                $table->string('courier_provider', 30)->nullable()->after('order_tracking_code');
            }
            if (!Schema::hasColumn('sales_orders', 'courier_consignment_id')) {
                $table->string('courier_consignment_id', 100)->nullable()->after('courier_provider');
            }
            if (!Schema::hasColumn('sales_orders', 'courier_tracking_code')) {
                $table->string('courier_tracking_code', 100)->nullable()->after('courier_consignment_id');
            }
            if (!Schema::hasColumn('sales_orders', 'courier_status')) {
                $table->string('courier_status', 50)->nullable()->after('courier_tracking_code');
            }
            if (!Schema::hasColumn('sales_orders', 'courier_dispatched_at')) {
                $table->timestamp('courier_dispatched_at')->nullable()->after('courier_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn([
                'courier_provider',
                'courier_consignment_id',
                'courier_tracking_code',
                'courier_status',
                'courier_dispatched_at',
            ]);
        });
    }
};
