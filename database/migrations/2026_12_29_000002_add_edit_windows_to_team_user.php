<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('team_user', 'edit_windows')) {
            Schema::table('team_user', function (Blueprint $table) {
                $table->json('edit_windows')->nullable()->after('warehouse_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('team_user', 'edit_windows')) {
            Schema::table('team_user', function (Blueprint $table) {
                $table->dropColumn('edit_windows');
            });
        }
    }
};
