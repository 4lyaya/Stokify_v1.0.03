<?php

namespace Database\Seeders;

use App\Models\Riwayat;
use App\Models\Barang;
use App\Models\User;
use Illuminate\Database\Seeder;

class RiwayatSeeder extends Seeder
{
    public function run(): void
    {
        $barangs = Barang::all();
        $users = User::all();

        // Buat 20 riwayat stok acak
        foreach (range(1, 20) as $i) {
            Riwayat::create([
                'barang_id' => $barangs->random()->id,
                'user_id' => $users->random()->id,
                'jumlah' => rand(1, 20),
                'jenis' => ['masuk', 'keluar'][rand(0, 1)],
                'keterangan' => fake()->optional()->sentence(),
                'created_at' => now()->subDays(rand(0, 30)),
            ]);
        }
    }
}
