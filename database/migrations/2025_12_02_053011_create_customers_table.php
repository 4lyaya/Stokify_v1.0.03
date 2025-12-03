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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Kode customer unik
            $table->string('name'); // Nama customer
            $table->enum('type', ['individual', 'company', 'government'])->default('individual'); // Tipe customer
            $table->string('email')->nullable(); // Email
            $table->string('phone')->nullable(); // Telepon
            $table->string('contact_person')->nullable(); // Nama kontak
            $table->string('contact_phone')->nullable(); // Telepon kontak
            $table->text('address')->nullable(); // Alamat
            $table->string('city')->nullable(); // Kota
            $table->string('state')->nullable(); // Provinsi
            $table->string('country')->nullable(); // Negara
            $table->string('postal_code')->nullable(); // Kode pos
            $table->string('website')->nullable(); // Website
            $table->string('tax_id')->nullable(); // NPWP
            $table->enum('status', ['active', 'inactive', 'blacklisted'])->default('active'); // Status
            $table->enum('payment_terms', ['cod', 'net_7', 'net_15', 'net_30', 'net_60'])->default('net_30'); // Syarat pembayaran
            $table->decimal('credit_limit', 15, 2)->nullable(); // Batas kredit
            $table->decimal('current_balance', 15, 2)->default(0); // Saldo saat ini
            $table->text('notes')->nullable(); // Catatan
            $table->json('bank_accounts')->nullable(); // Rekening bank
            $table->json('preferences')->nullable(); // Preferensi
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes(); // Soft delete
            $table->timestamps();

            // Index untuk performa query
            $table->index(['code', 'name']);
            $table->index('type');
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
        Schema::dropIfExists('customers');
    }
};
