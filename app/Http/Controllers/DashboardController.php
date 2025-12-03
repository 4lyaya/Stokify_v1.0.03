<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Riwayat;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $totalBarang = Barang::count();
        $barangHampirHabis = Barang::whereColumn('stok', '<=', 'stok_minimal')->count();

        $barangMasuk = Riwayat::where('jenis', 'masuk')
            ->whereMonth('created_at', Carbon::now()->month)
            ->sum('jumlah');

        $barangKeluar = Riwayat::where('jenis', 'keluar')
            ->whereMonth('created_at', Carbon::now()->month)
            ->sum('jumlah');

        $stokData = Barang::orderBy('created_at')->pluck('stok');
        $stokCategories = Barang::orderBy('created_at')->pluck('nama_barang');

        $popularItems = Riwayat::where('jenis', 'keluar')
            ->selectRaw('barang_id, sum(jumlah) as total')
            ->groupBy('barang_id')
            ->orderByDesc('total')
            ->limit(5)
            ->with('barang')
            ->get();

        $popularData = $popularItems->pluck('total');
        $popularCategories = $popularItems->pluck('barang.nama_barang');

        return view('dashboard', compact(
            'totalBarang',
            'barangHampirHabis',
            'barangMasuk',
            'barangKeluar',
            'stokData',
            'stokCategories',
            'popularData',
            'popularCategories'
        ));
    }
}