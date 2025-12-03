<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique()->nullable(); // Tambahan untuk login alternatif
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->enum('role', ['admin_gudang', 'operator', 'supervisor'])->default('operator'); // Ditambah supervisor
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active'); // Status tambahan
            $table->string('phone')->nullable(); // Nomor telepon
            $table->string('avatar')->nullable(); // Foto profil
            $table->date('last_login_at')->nullable(); // Last login
            $table->integer('login_count')->default(0); // Counter login
            $table->foreignId('created_by')->nullable()->constrained('users'); // Audit trail
            $table->softDeletes(); // Soft delete
            $table->rememberToken();
            $table->timestamps();

            // Index untuk pencarian
            $table->index(['name', 'email', 'username']);
            $table->index('status');
            $table->index('role');

            // Json
            $table->json('notification_preferences')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
