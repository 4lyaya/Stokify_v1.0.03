@extends('components.layout')

@section('title', 'Riwayat Transaksi')

@section('content')
    <div class="space-y-6">
        <div class="flex justify-between items-center">
            <h1 class="text-2xl font-semibold text-gray-900">Riwayat Transaksi Barang</h1>

            <div class="flex space-x-3">
                <a href="{{ route('riwayat.export') }}"
                    class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    Export Excel
                </a>

                <div class="relative">
                    <select id="jenisFilter" onchange="filterRiwayat()"
                        class="block appearance-none bg-white border border-gray-300 text-gray-700 py-2 px-4 pr-8 rounded-md leading-tight focus:outline-none focus:ring-yellow-500 focus:border-yellow-500">
                        <option value="">Semua Jenis</option>
                        <option value="masuk" @if(request('jenis') == 'masuk') selected @endif>Barang Masuk</option>
                        <option value="keluar" @if(request('jenis') == 'keluar') selected @endif>Barang Keluar</option>
                    </select>
                </div>

                <div class="relative">
                    <input type="date" id="tanggalFilter" value="{{ request('tanggal') }}" onchange="filterRiwayat()"
                        class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:ring-yellow-500 focus:border-yellow-500 sm:text-sm">
                </div>
            </div>
        </div>

        <div class="bg-white shadow overflow-hidden sm:rounded-lg">
            <div class="px-4 py-5 sm:px-6 border-b border-gray-200">
                <div class="flex justify-between items-center">
                    <div>
                        <h3 class="text-lg leading-6 font-medium text-gray-900">Daftar Transaksi</h3>
                        <p class="mt-1 max-w-2xl text-sm text-gray-500">Semua riwayat masuk dan keluar barang</p>
                    </div>

                    <div class="relative">
                        <input type="text" id="searchRiwayat" placeholder="Cari transaksi..."
                            class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:ring-yellow-500 focus:border-yellow-500 sm:text-sm"
                            value="{{ request('search') }}">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-5 w-5 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z"
                                    clip-rule="evenodd" />
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Tanggal</th>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kode
                                Barang</th>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nama
                                Barang</th>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Jenis
                            </th>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Jumlah</th>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Operator</th>
                            <th scope="col"
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse ($riwayat as $item)
                            <tr class="@if($loop->odd) bg-gray-50 @endif">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    {{ $item->created_at->format('d M Y H:i') }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                    {{ $item->barang->kode_barang }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $item->barang->nama_barang }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <span
                                        class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                        @if($item->jenis == 'masuk') bg-green-100 text-green-800 @else bg-red-100 text-red-800 @endif">
                                        {{ $item->jenis == 'masuk' ? 'Masuk' : 'Keluar' }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $item->jumlah }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $item->user->name }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $item->keterangan ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">Tidak ada data transaksi
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 sm:px-6">
                {{ $riwayat->links() }}
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function filterRiwayat() {
            const jenis = document.getElementById('jenisFilter').value;
            const tanggal = document.getElementById('tanggalFilter').value;
            const search = document.getElementById('searchRiwayat').value;

            let url = "{{ route('riwayat.index') }}?";

            if (jenis) url += `jenis=${jenis}&`;
            if (tanggal) url += `tanggal=${tanggal}&`;
            if (search) url += `search=${search}`;

            window.location.href = url;
        }

        document.getElementById('searchRiwayat').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                filterRiwayat();
            }
        });
    </script>
@endpush