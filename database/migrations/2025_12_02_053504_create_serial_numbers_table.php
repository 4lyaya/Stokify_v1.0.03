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
        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->onDelete('cascade');
            $table->string('serial_number')->unique();
            $table->enum('status', [
                'available',
                'allocated',
                'sold',
                'returned',
                'damaged',
                'lost',
                'expired',
                'reserved'
            ])->default('available');
            $table->foreignId('current_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->foreignId('current_transaction_id')->nullable()->constrained('transactions')->onDelete('set null');
            $table->foreignId('current_transaction_item_id')->nullable()->constrained('transaction_items')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->json('specifications')->nullable();
            $table->date('manufacture_date')->nullable();
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_end_date')->nullable();
            $table->string('batch_number')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['item_id', 'status']);
            $table->index('serial_number');
            $table->index('status');
            $table->index('batch_number');
            $table->index('current_location_id');
            $table->index('current_transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
    }
};
