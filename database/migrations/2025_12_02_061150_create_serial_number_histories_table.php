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
        Schema::create('serial_number_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serial_number_id')->constrained()->onDelete('cascade');
            $table->enum('action', [
                'created',
                'allocated',
                'sold',
                'returned',
                'damaged',
                'lost',
                'expired',
                'reserved',
                'location_changed',
                'status_changed',
                'warranty_updated',
                'specification_updated',
                'transferred',
                'inspected',
                'repaired',
                'disposed'
            ]);
            $table->foreignId('transaction_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('from_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->string('from_status')->nullable(); // Status sebelumnya
            $table->string('to_status')->nullable(); // Status baru
            $table->json('from_specifications')->nullable(); // Spesifikasi sebelumnya
            $table->json('to_specifications')->nullable(); // Spesifikasi baru
            $table->date('from_warranty_end_date')->nullable(); // Garansi sebelumnya
            $table->date('to_warranty_end_date')->nullable(); // Garansi baru
            $table->text('notes')->nullable(); // Catatan
            $table->json('metadata')->nullable(); // Data tambahan
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->timestamps();

            // Index untuk performa query
            $table->index(['serial_number_id', 'created_at']);
            $table->index('action');
            $table->index('transaction_id');
            $table->index(['from_location_id', 'to_location_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('serial_number_histories');
    }
};
