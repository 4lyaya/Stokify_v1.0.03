@extends('components.layout')

@section('title', 'Dashboard')

@section('content')
    <div class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <!-- Statistik -->
            <div class="bg-white p-6 rounded-lg shadow-md">
                <h3 class="text-lg font-medium text-gray-900">Total Barang</h3>
                <p class="mt-2 text-3xl font-bold text-yellow-600">{{ $totalBarang }}</p>
            </div>

            <div class="bg-white p-6 rounded-lg shadow-md">
                <h3 class="text-lg font-medium text-gray-900">Barang Hampir Habis</h3>
                <p class="mt-2 text-3xl font-bold text-red-600">{{ $barangHampirHabis }}</p>
            </div>

            <div class="bg-white p-6 rounded-lg shadow-md">
                <h3 class="text-lg font-medium text-gray-900">Barang Masuk (Bulan Ini)</h3>
                <p class="mt-2 text-3xl font-bold text-green-600">{{ $barangMasuk }}</p>
            </div>

            <div class="bg-white p-6 rounded-lg shadow-md">
                <h3 class="text-lg font-medium text-gray-900">Barang Keluar (Bulan Ini)</h3>
                <p class="mt-2 text-3xl font-bold text-blue-600">{{ $barangKeluar }}</p>
            </div>
        </div>

        <!-- Grafik -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            @include('components.chart', [
                'title' => 'Pergerakan Stok',
                'chartId' => 'stokChart',
                'chartData' => $stokData,
                'chartCategories' => $stokCategories
            ])

            @include('components.chart', [
                'title' => 'Barang Populer',
                'chartId' => 'popularChart',
                'chartData' => $popularData,
                'chartCategories' => $popularCategories
            ])
        </div>
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/charts.js', 'resources/js/pages/dashboard.js'])
@endpush