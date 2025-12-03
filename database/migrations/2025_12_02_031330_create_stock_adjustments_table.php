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
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->onDelete('cascade');
            $table->foreignId('adjusted_by')->constrained('users')->onDelete('cascade');
            $table->foreignId('warehouse_id')->nullable()->constrained()->onDelete('set null'); // Jika ada multi gudang
            $table->string('adjustment_number')->unique(); // Nomor penyesuaian unik
            $table->enum('type', ['increase', 'decrease', 'correction', 'opname']); // Jenis penyesuaian
            $table->integer('old_quantity')->default(0); // Stok lama
            $table->integer('new_quantity')->default(0); // Stok baru
            $table->integer('adjustment')->default(0); // Selisih (bisa positif/negatif)
            $table->decimal('old_value', 15, 2)->nullable(); // Nilai lama (jika menggunakan valuasi)
            $table->decimal('new_value', 15, 2)->nullable(); // Nilai baru (jika menggunakan valuasi)
            $table->enum('reason', [
                'stock_opname',
                'damaged',
                'expired',
                'lost',
                'theft',
                'system_correction',
                'return_supplier',
                'sample',
                'donation',
                'other'
            ]); // Alasan penyesuaian
            $table->text('note')->nullable(); // Keterangan tambahan
            $table->date('adjustment_date')->default(now()); // Tanggal penyesuaian
            $table->json('attachments')->nullable(); // Bukti/lampiran (path file)
            $table->enum('status', ['pending', 'approved', 'rejected', 'completed'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['item_id', 'adjustment_date']);
            $table->index(['adjusted_by', 'created_at']);
            $table->index('adjustment_number');
            $table->index('type');
            $table->index('reason');
            $table->index('status');
            $table->index(['warehouse_id', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
