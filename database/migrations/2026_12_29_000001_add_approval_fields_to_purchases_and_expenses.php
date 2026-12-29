<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['purchase_orders', 'expenses'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'approval_status')) {
                    $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('approved');
                    $table->index(['team_id', 'approval_status'], "{$tableName}_team_approval_idx");
                }
                if (!Schema::hasColumn($tableName, 'approved_by')) {
                    $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn($tableName, 'approved_at')) {
                    $table->timestamp('approved_at')->nullable();
                }
                if (!Schema::hasColumn($tableName, 'rejection_reason')) {
                    $table->string('rejection_reason', 500)->nullable();
                }
            });
        }

        // Seed approval permissions so they appear immediately in /settings/team Roles & Permissions
        foreach (['approve-purchases', 'approve-expenses'] as $perm) {
            Permission::firstOrCreate([
                'name' => $perm,
                'guard_name' => 'web',
            ]);
        }
    }

    public function down(): void
    {
        foreach (['purchase_orders', 'expenses'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'approval_status')) {
                    $table->dropIndex("{$tableName}_team_approval_idx");
                    $table->dropColumn('approval_status');
                }
                if (Schema::hasColumn($tableName, 'approved_by')) {
                    $table->dropConstrainedForeignId('approved_by');
                }
                if (Schema::hasColumn($tableName, 'approved_at')) {
                    $table->dropColumn('approved_at');
                }
                if (Schema::hasColumn($tableName, 'rejection_reason')) {
                    $table->dropColumn('rejection_reason');
                }
            });
        }
    }
};
