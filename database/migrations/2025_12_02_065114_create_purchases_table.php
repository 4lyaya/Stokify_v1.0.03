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
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_number')->unique(); // Nomor pembelian
            $table->foreignId('supplier_id')->constrained()->onDelete('cascade');
            $table->foreignId('warehouse_id')->constrained()->onDelete('cascade');
            $table->date('order_date'); // Tanggal pemesanan
            $table->date('expected_delivery_date')->nullable(); // Tanggal pengiriman yang diharapkan
            $table->date('delivery_date')->nullable(); // Tanggal pengiriman aktual
            $table->enum('status', [
                'draft',
                'pending',
                'ordered',
                'partially_received',
                'received',
                'cancelled',
                'rejected'
            ])->default('draft');
            $table->enum('payment_status', [
                'pending',
                'partial',
                'paid',
                'overdue'
            ])->default('pending');
            $table->enum('shipping_status', [
                'pending',
                'processing',
                'shipped',
                'delivered',
                'returned'
            ])->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('shipping_cost', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('balance_due', 15, 2)->default(0);
            $table->decimal('total_ordered_quantity', 10, 2)->default(0); // Total quantity dipesan
            $table->decimal('total_received_quantity', 10, 2)->default(0); // Total quantity diterima
            $table->string('invoice_number')->nullable()->unique(); // Nomor invoice supplier
            $table->string('reference_number')->nullable(); // Nomor referensi
            $table->string('tracking_number')->nullable(); // Nomor tracking pengiriman
            $table->string('shipping_carrier')->nullable(); // Kurir pengiriman
            $table->text('notes')->nullable(); // Catatan
            $table->text('terms_and_conditions')->nullable(); // Syarat dan ketentuan
            $table->json('attachments')->nullable(); // Lampiran
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('received_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['purchase_number', 'order_date']);
            $table->index(['supplier_id', 'order_date']);
            $table->index('status');
            $table->index('payment_status');
            $table->index('shipping_status');
            $table->index('order_date');
            $table->index('expected_delivery_date');
            $table->index('delivery_date');
            $table->index('invoice_number');
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
