<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
            $table->string('action', 100); // Contoh: create, update, delete, login, logout
            $table->string('model_type')->nullable(); // Nama model yang diakses
            $table->unsignedBigInteger('model_id')->nullable(); // ID model yang diakses
            $table->json('old_data')->nullable(); // Data sebelum perubahan
            $table->json('new_data')->nullable(); // Data setelah perubahan
            $table->text('description')->nullable(); // Deskripsi aktivitas
            $table->string('ip_address', 45)->nullable(); // IPv4/IPv6
            $table->string('user_agent')->nullable(); // Browser/device info
            $table->string('url')->nullable(); // URL akses
            $table->string('method', 10)->nullable(); // HTTP method
            $table->json('request_data')->nullable(); // Data request
            $table->integer('status_code')->nullable(); // HTTP status code
            $table->string('level', 20)->default('info'); // info, warning, error, critical
            $table->timestamps();

            // Index untuk performa query
            $table->index(['user_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['model_type', 'model_id']);
            $table->index('level');
            $table->index('ip_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
