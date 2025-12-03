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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Kode gudang
            $table->string('name'); // Nama gudang
            $table->string('type')->default('warehouse'); // warehouse, store, shelf, bin
            $table->foreignId('parent_id')->nullable()->constrained('warehouses')->onDelete('cascade'); // Hierarki
            $table->string('address')->nullable(); // Alamat
            $table->string('city')->nullable(); // Kota
            $table->string('state')->nullable(); // Provinsi
            $table->string('country')->nullable(); // Negara
            $table->string('postal_code')->nullable(); // Kode pos
            $table->decimal('area', 10, 2)->nullable(); // Luas (m²)
            $table->decimal('capacity', 15, 2)->nullable(); // Kapasitas
            $table->string('contact_person')->nullable(); // Kontak
            $table->string('contact_phone')->nullable(); // Telepon kontak
            $table->string('contact_email')->nullable(); // Email kontak
            $table->enum('status', ['active', 'inactive', 'maintenance', 'closed'])->default('active'); // Status
            $table->boolean('is_default')->default(false); // Gudang default
            $table->json('zones')->nullable(); // Zona dalam gudang
            $table->json('rack_configuration')->nullable(); // Konfigurasi rak
            $table->text('notes')->nullable(); // Catatan
            $table->foreignId('manager_id')->nullable()->constrained('users')->onDelete('set null'); // Manager
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes(); // Soft delete
            $table->timestamps();

            // Index untuk performa query
            $table->index(['code', 'name']);
            $table->index('type');
            $table->index('status');
            $table->index('is_default');
            $table->index('parent_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
