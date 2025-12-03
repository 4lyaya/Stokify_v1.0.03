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
        Schema::create('histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->onDelete('cascade'); // Ubah dari barang_id ke item_id
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('reference_number')->unique()->nullable(); // Nomor referensi unik
            $table->enum('type', [
                'stock_in',           // Stok masuk
                'stock_out',          // Stok keluar
                'adjustment',         // Penyesuaian
                'transfer',          // Transfer antar gudang
                'return',            // Retur
                'damage',            // Kerusakan
                'expired',           // Kadaluarsa
                'audit',             // Audit
                'initial',           // Stok awal
                'correction'         // Koreksi
            ]);
            $table->integer('quantity_before')->default(0); // Kuantitas sebelum
            $table->integer('quantity_after')->default(0); // Kuantitas setelah
            $table->integer('quantity_change')->default(0); // Perubahan kuantitas (bisa positif/negatif)
            $table->decimal('value_before', 15, 2)->nullable(); // Nilai sebelum
            $table->decimal('value_after', 15, 2)->nullable(); // Nilai setelah
            $table->decimal('unit_price', 15, 2)->nullable(); // Harga satuan
            $table->decimal('total_value', 15, 2)->nullable(); // Total nilai
            $table->foreignId('related_id')->nullable(); // ID terkait (stock_adjustment_id, transaction_id, etc)
            $table->string('related_type')->nullable(); // Tipe terkait (App\Models\StockAdjustment, etc)
            $table->foreignId('source_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->foreignId('destination_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->enum('status', ['pending', 'completed', 'cancelled', 'rejected'])->default('completed');
            $table->text('notes')->nullable(); // Ubah dari keterangan ke notes
            $table->json('metadata')->nullable(); // Data tambahan dalam JSON
            $table->date('effective_date')->default(now()); // Tanggal efektif
            $table->string('document_number')->nullable(); // Nomor dokumen (PO, DO, etc)
            $table->string('document_reference')->nullable(); // Referensi dokumen eksternal
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->softDeletes(); // Soft delete
            $table->timestamps();

            // Index untuk performa query
            $table->index(['item_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('type');
            $table->index('status');
            $table->index('reference_number');
            $table->index('document_number');
            $table->index('effective_date');
            $table->index(['related_id', 'related_type']);
            $table->index(['source_location_id', 'destination_location_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('histories');
    }
};
