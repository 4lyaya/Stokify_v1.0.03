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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Kode kategori unik
            $table->string('name'); // Nama kategori
            $table->string('slug')->unique(); // Slug untuk URL
            $table->text('description')->nullable(); // Deskripsi kategori
            $table->string('image')->nullable(); // Gambar kategori
            $table->enum('status', ['active', 'inactive'])->default('active'); // Status kategori
            $table->integer('sort_order')->default(0); // Urutan tampilan
            $table->foreignId('parent_id')->nullable()->constrained('categories')->onDelete('cascade'); // Kategori induk (nested)
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();

            // Index untuk performa query
            $table->index(['status', 'sort_order']);
            $table->index(['parent_id', 'status']);
            $table->index('slug');
            $table->index('code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
