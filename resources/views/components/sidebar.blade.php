<div class="hidden md:flex md:flex-shrink-0">
    <div class="flex flex-col w-64 bg-yellow-700 text-white border-r border-yellow-600">
        <div class="flex flex-col flex-grow pt-5 pb-4 overflow-y-auto">
            <!-- Sidebar Header -->
            <div class="flex items-center flex-shrink-0 px-4 mb-6">
                <span class="text-lg font-semibold tracking-wide">MENU UTAMA</span>
            </div>

            <!-- Navigation Items -->
            <nav class="flex-1 px-2 space-y-1">
                <!-- Dashboard -->
                <a href="{{ route('dashboard') }}"
                    class="@if(request()->routeIs('dashboard')) bg-yellow-800 @endif group flex items-center px-3 py-2.5 text-sm font-medium rounded-md hover:bg-yellow-800 transition-colors duration-150">
                    <svg class="mr-3 h-5 w-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    <span class="truncate">Dashboard</span>
                </a>

                <!-- Barang Management -->
                <a href="{{ route('barang.index') }}"
                    class="@if(request()->routeIs('barang.*')) bg-yellow-800 @endif group flex items-center px-3 py-2.5 text-sm font-medium rounded-md hover:bg-yellow-800 transition-colors duration-150">
                    <svg class="mr-3 h-5 w-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                    <span class="truncate">Manajemen Barang</span>
                </a>

                <!-- Transaction History -->
                <a href="{{ route('riwayat.index') }}"
                    class="@if(request()->routeIs('riwayat.*')) bg-yellow-800 @endif group flex items-center px-3 py-2.5 text-sm font-medium rounded-md hover:bg-yellow-800 transition-colors duration-150">
                    <svg class="mr-3 h-5 w-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                    <span class="truncate">Riwayat Transaksi</span>
                </a>

                <!-- User Management (Admin Only) -->
                @if(auth()->check() && auth()->user()->isAdminGudang())
                    <a href="{{ route('users.index') }}"
                        class="@if(request()->routeIs('users.*')) bg-yellow-800 @endif group flex items-center px-3 py-2.5 text-sm font-medium rounded-md hover:bg-yellow-800 transition-colors duration-150">
                        <svg class="mr-3 h-5 w-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                            stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <span class="truncate">Manajemen User</span>
                    </a>
                @endif
            </nav>

            <!-- Bottom Spacer -->
            <div class="flex-grow"></div>

            <!-- Current User Info -->
            <div class="px-4 pt-4 pb-2 border-t border-yellow-600">
                <div class="flex items-center">
                    <div class="ml-3">
                        <p class="text-sm font-medium truncate">{{ Auth::user()->name ?? 'Guest' }}</p>
                        <p class="text-xs text-yellow-200 truncate">{{ Auth::user()->email ?? '' }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>