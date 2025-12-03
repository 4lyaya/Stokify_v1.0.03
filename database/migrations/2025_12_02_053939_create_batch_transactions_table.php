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
        Schema::create('batch_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_number_id')->constrained()->onDelete('cascade');
            $table->foreignId('transaction_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('related_batch_id')->nullable()->constrained('batch_numbers')->onDelete('set null');
            $table->enum('type', [
                'addition',
                'consumption',
                'transfer_in',
                'transfer_out',
                'adjustment',
                'expiry',
                'damage',
                'return'
            ]);
            $table->decimal('quantity', 10, 2);
            $table->decimal('quantity_before', 10, 2)->default(0);
            $table->decimal('quantity_after', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->timestamps();

            // Index untuk performa query
            $table->index(['batch_number_id', 'created_at']);
            $table->index('transaction_id');
            $table->index('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batch_transactions');
    }
};
