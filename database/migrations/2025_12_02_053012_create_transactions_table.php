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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number')->unique(); // Nomor transaksi unik
            $table->enum('type', [
                'purchase',         // Pembelian
                'sale',            // Penjualan
                'return_sale',     // Retur penjualan
                'return_purchase', // Retur pembelian
                'transfer',        // Transfer
                'adjustment',      // Penyesuaian
                'audit',           // Audit
                'production',      // Produksi
                'consumption',     // Konsumsi
            ]);
            $table->enum('status', [
                'draft',
                'pending',
                'approved',
                'completed',
                'cancelled',
                'rejected',
                'partially_completed'
            ])->default('draft');
            $table->foreignId('supplier_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('customer_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('warehouse_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('source_warehouse_id')->nullable()->constrained('warehouses')->onDelete('set null');
            $table->foreignId('destination_warehouse_id')->nullable()->constrained('warehouses')->onDelete('set null');
            $table->date('transaction_date')->default(now());
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('shipping_cost', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('balance_due', 15, 2)->default(0);
            $table->enum('payment_status', [
                'pending',
                'partial',
                'paid',
                'overdue',
                'refunded'
            ])->default('pending');
            $table->enum('payment_method', [
                'cash',
                'bank_transfer',
                'credit_card',
                'debit_card',
                'check',
                'online',
                'credit'
            ])->nullable();
            $table->string('invoice_number')->nullable()->unique();
            $table->string('reference_number')->nullable();
            $table->text('notes')->nullable();
            $table->json('terms_and_conditions')->nullable();
            $table->json('attachments')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['transaction_number', 'transaction_date']);
            $table->index(['type', 'status']);
            $table->index('transaction_date');
            $table->index('status');
            $table->index('payment_status');
            $table->index('supplier_id');
            $table->index('customer_id');
            $table->index('warehouse_id');
            $table->index('invoice_number');
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
