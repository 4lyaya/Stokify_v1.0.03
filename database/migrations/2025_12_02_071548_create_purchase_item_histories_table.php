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
        Schema::create('purchase_item_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_item_id')->constrained()->onDelete('cascade');
            $table->foreignId('purchase_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('item_id')->nullable()->constrained()->onDelete('set null');
            $table->enum('action', [
                'created',
                'updated',
                'received',
                'partially_received',
                'cancelled',
                'returned',
                'damaged',
                'expired',
                'price_adjusted',
                'quantity_adjusted',
                'status_changed',
                'location_changed',
                'approved',
                'rejected',
                'quality_check_passed',
                'quality_check_failed',
                'disposed',
                'transferred'
            ]);
            $table->decimal('quantity_before', 10, 2)->nullable();
            $table->decimal('quantity_after', 10, 2)->nullable();
            $table->decimal('quantity_change', 10, 2)->nullable();
            $table->decimal('unit_price_before', 15, 2)->nullable();
            $table->decimal('unit_price_after', 15, 2)->nullable();
            $table->decimal('total_price_before', 15, 2)->nullable();
            $table->decimal('total_price_after', 15, 2)->nullable();
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->foreignId('from_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->timestamps();

            // Index untuk performa query
            $table->index(['purchase_item_id', 'created_at']);
            $table->index(['purchase_id', 'created_at']);
            $table->index(['item_id', 'created_at']);
            $table->index('action');
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_item_histories');
    }
};
