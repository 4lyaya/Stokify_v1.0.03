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
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Ubah dari kode_barang ke code
            $table->string('name'); // Ubah dari nama_barang ke name
            $table->text('description')->nullable(); // Ubah dari deskripsi ke description
            $table->integer('stock_quantity')->default(0); // Ubah dari stok ke stock_quantity
            $table->integer('min_stock')->default(0); // Ubah dari stok_minimal ke min_stock
            $table->decimal('unit_price', 15, 2)->default(0); // Ubah dari harga ke unit_price
            $table->string('unit_type')->default('pcs'); // Satuan (pcs, kg, liter, etc)
            $table->decimal('purchase_price', 15, 2)->nullable(); // Harga beli
            $table->decimal('selling_price', 15, 2)->nullable(); // Harga jual
            $table->foreignId('category_id')->nullable()->constrained()->onDelete('set null'); // Kategori
            $table->foreignId('supplier_id')->nullable()->constrained()->onDelete('set null'); // Supplier
            $table->string('location')->nullable(); // Ubah dari lokasi ke location
            $table->enum('status', ['active', 'inactive', 'discontinued'])->default('active');
            $table->string('barcode')->nullable()->unique(); // Barcode
            $table->string('image')->nullable(); // Gambar barang
            $table->json('specifications')->nullable(); // Spesifikasi teknis
            $table->decimal('weight', 10, 2)->nullable(); // Berat
            $table->decimal('dimension_length', 10, 2)->nullable(); // Panjang
            $table->decimal('dimension_width', 10, 2)->nullable(); // Lebar
            $table->decimal('dimension_height', 10, 2)->nullable(); // Tinggi
            $table->boolean('is_serialized')->default(false); // Barang dengan serial number
            $table->boolean('is_batched')->default(false); // Barang dengan batch number
            $table->date('expiry_date')->nullable(); // Tanggal kadaluarsa
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['code', 'name']);
            $table->index('status');
            $table->index('category_id');
            $table->index('supplier_id');
            $table->index(['stock_quantity', 'min_stock']);
            $table->index('location');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
