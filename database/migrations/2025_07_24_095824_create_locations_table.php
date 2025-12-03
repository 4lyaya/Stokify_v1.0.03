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
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Kode lokasi unik
            $table->string('name'); // Nama lokasi
            $table->string('type')->default('shelf'); // shelf, rack, bin, room, area
            $table->foreignId('parent_id')->nullable()->constrained('locations')->onDelete('cascade'); // Hierarki
            $table->foreignId('warehouse_id')->nullable()->constrained()->onDelete('cascade'); // Relasi ke gudang
            $table->string('zone', 20)->nullable();
            $table->string('row', 20)->nullable();
            $table->string('column', 20)->nullable();
            $table->string('level', 20)->nullable();
            $table->decimal('capacity', 15, 2)->nullable(); // Kapasitas (volume atau nilai)
            $table->decimal('width', 10, 2)->nullable(); // Lebar (cm)
            $table->decimal('height', 10, 2)->nullable(); // Tinggi (cm)
            $table->decimal('depth', 10, 2)->nullable(); // Kedalaman (cm)
            $table->decimal('current_utilization', 5, 2)->default(0); // Persentase penggunaan saat ini
            $table->enum('status', ['active', 'inactive', 'maintenance', 'full'])->default('active');
            $table->boolean('is_pickable')->default(true); // Apakah bisa di-pick dari lokasi ini
            $table->boolean('is_storable')->default(true); // Apakah bisa disimpan ke lokasi ini
            $table->text('notes')->nullable(); // Catatan
            $table->json('dimensions')->nullable(); // Dimensi tambahan
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes(); // Soft delete
            $table->timestamps();

            // Index untuk performa query
            $table->index(['code', 'name']);
            $table->index(['warehouse_id', 'type']);
            $table->index(['zone', 'row', 'column', 'level']);
            $table->index('status');
            $table->index('parent_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
