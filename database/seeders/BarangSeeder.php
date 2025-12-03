<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BarangSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('barangs')->insert([
            [
                'kode_barang' => 'BRG001',
                'nama_barang' => 'Laptop Lenovo ThinkPad',
                'deskripsi' => 'Laptop untuk kebutuhan kantor',
                'stok' => 15,
                'stok_minimal' => 5,
                'harga' => 8500000,
                'lokasi' => 'Rak A1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'kode_barang' => 'BRG002',
                'nama_barang' => 'Mouse Logitech M170',
                'deskripsi' => 'Mouse wireless nyaman digunakan',
                'stok' => 40,
                'stok_minimal' => 10,
                'harga' => 150000,
                'lokasi' => 'Rak B2',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'kode_barang' => 'BRG003',
                'nama_barang' => 'Proyektor Epson X05',
                'deskripsi' => 'Proyektor untuk presentasi ruangan besar',
                'stok' => 8,
                'stok_minimal' => 2,
                'harga' => 5500000,
                'lokasi' => 'Rak C1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
