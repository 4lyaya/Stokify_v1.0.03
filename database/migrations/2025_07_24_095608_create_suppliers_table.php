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
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Kode supplier unik
            $table->string('name'); // Nama supplier
            $table->string('email')->nullable(); // Email supplier
            $table->string('phone')->nullable(); // Telepon supplier
            $table->string('contact_person')->nullable(); // Nama kontak
            $table->string('contact_phone')->nullable(); // Telepon kontak
            $table->text('address')->nullable(); // Alamat lengkap
            $table->string('city')->nullable(); // Kota
            $table->string('state')->nullable(); // Provinsi
            $table->string('country')->nullable(); // Negara
            $table->string('postal_code')->nullable(); // Kode pos
            $table->string('website')->nullable(); // Website
            $table->string('tax_id')->nullable(); // NPWP
            $table->enum('status', ['active', 'inactive', 'blacklisted'])->default('active'); // Status supplier
            $table->enum('payment_terms', ['cod', 'net_7', 'net_15', 'net_30', 'net_60'])->default('net_30'); // Syarat pembayaran
            $table->text('notes')->nullable(); // Catatan
            $table->decimal('credit_limit', 15, 2)->nullable(); // Batas kredit
            $table->decimal('current_balance', 15, 2)->default(0); // Saldo saat ini
            $table->json('bank_accounts')->nullable(); // Informasi rekening bank
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['code', 'name']);
            $table->index('status');
            $table->index('email');
            $table->index('phone');
            $table->index('city');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
