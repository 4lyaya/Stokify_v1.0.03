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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->onDelete('cascade');
            $table->string('payment_number')->unique(); // Nomor pembayaran
            $table->decimal('amount', 15, 2); // Jumlah pembayaran
            $table->date('payment_date'); // Tanggal pembayaran
            $table->enum('payment_method', [
                'cash',
                'bank_transfer',
                'credit_card',
                'debit_card',
                'check',
                'online',
                'credit'
            ]);
            $table->string('reference_number')->nullable(); // Nomor referensi
            $table->string('bank_name')->nullable(); // Nama bank
            $table->string('account_number')->nullable(); // Nomor rekening
            $table->string('account_holder')->nullable(); // Pemilik rekening
            $table->string('check_number')->nullable(); // Nomor cek
            $table->date('check_date')->nullable(); // Tanggal cek
            $table->date('due_date')->nullable(); // Jatuh tempo cek
            $table->enum('status', ['pending', 'completed', 'cancelled', 'rejected', 'refunded'])->default('pending');
            $table->text('notes')->nullable(); // Catatan
            $table->json('attachments')->nullable(); // Bukti pembayaran
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->softDeletes(); // Soft delete
            $table->timestamps();

            // Index untuk performa query
            $table->index(['payment_number', 'payment_date']);
            $table->index('transaction_id');
            $table->index('payment_method');
            $table->index('status');
            $table->index('payment_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
