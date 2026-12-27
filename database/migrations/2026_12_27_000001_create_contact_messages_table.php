<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->index();
            $table->string('name');
            $table->string('email');
            $table->string('subject');
            $table->text('message')->nullable();
            $table->string('status', 30)->default('new')->index();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status', 'created_at'], 'idx_contact_team_status_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
