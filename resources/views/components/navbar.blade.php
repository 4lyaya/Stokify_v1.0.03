<nav class="bg-yellow-600 text-white shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
        <div class="flex justify-between items-center h-14">
            <!-- Logo/Brand -->
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <span class="text-lg font-semibold tracking-tight">STOKIFY</span>
                </div>
            </div>

            <!-- Right side items -->
            <div class="flex items-center space-x-5">
                <!-- Notifications -->
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open"
                        class="p-1.5 rounded-full text-white hover:bg-yellow-500 focus:outline-none focus:ring-2 focus:ring-yellow-400 focus:ring-offset-2 focus:ring-offset-yellow-600 transition-colors"
                        aria-label="Notifikasi">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                        </svg>
                        @if(auth()->check() && auth()->user()->unreadNotifications->count())
                            <span
                                class="absolute top-0.5 right-0.5 h-2 w-2 rounded-full bg-red-400 ring-1 ring-white"></span>
                        @endif
                    </button>

                    <!-- Notification dropdown -->
                    <div x-show="open" @click.away="open = false" x-transition:enter="transition ease-out duration-100"
                        x-transition:enter-start="transform opacity-0 scale-95"
                        x-transition:enter-end="transform opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-75"
                        x-transition:leave-start="transform opacity-100 scale-100"
                        x-transition:leave-end="transform opacity-0 scale-95"
                        class="origin-top-right absolute right-0 mt-2 w-72 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 divide-y divide-gray-100 z-50">
                        <div class="px-4 py-2.5 bg-gray-50">
                            <p class="text-sm font-medium text-gray-900">Notifikasi</p>
                        </div>
                        <div class="py-1 max-h-80 overflow-y-auto">
                            @forelse(auth()->user()->unreadNotifications as $notification)
                                <a href="{{ route('barang.edit', $notification->data['barang_id']) }}"
                                    class="block px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors duration-100">
                                    <p class="font-medium truncate">{{ $notification->data['message'] }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">
                                        {{ $notification->created_at->diffForHumans() }}
                                    </p>
                                </a>
                            @empty
                                <div class="px-4 py-3 text-center">
                                    <p class="text-sm text-gray-500">Tidak ada notifikasi baru</p>
                                </div>
                            @endforelse
                        </div>
                        @if(auth()->check() && auth()->user()->unreadNotifications->count())
                            <div class="px-3 py-2 bg-gray-50 text-right border-t border-gray-100">
                                <button type="submit" form="mark-as-read"
                                    class="inline-flex items-center text-xs font-medium text-yellow-600 hover:text-yellow-800 transition-colors">
                                    Tandai sudah dibaca
                                </button>
                                <form id="mark-as-read" method="POST" action="{{ route('notifications.markAsRead') }}"
                                    class="hidden">
                                    @csrf
                                </form>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- User dropdown -->
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open"
                        class="flex items-center space-x-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-yellow-400 focus:ring-offset-2 focus:ring-offset-yellow-600 rounded-md group"
                        aria-label="Menu pengguna">
                        <span class="font-medium text-white group-hover:text-yellow-100 transition-colors">
                            {{ Auth::user()->name ?? 'Guest' }}
                        </span>
                        <svg class="h-4 w-4 text-white group-hover:text-yellow-100 transition-colors"
                            fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                clip-rule="evenodd" />
                        </svg>
                    </button>

                    <div x-show="open" @click.away="open = false" x-transition:enter="transition ease-out duration-100"
                        x-transition:enter-start="transform opacity-0 scale-95"
                        x-transition:enter-end="transform opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-75"
                        x-transition:leave-start="transform opacity-100 scale-100"
                        x-transition:leave-end="transform opacity-0 scale-95"
                        class="origin-top-right absolute right-0 mt-2 w-48 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 py-1 z-50">
                        <a href="{{ route('profile') }}"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                            <div class="flex items-center">
                                <svg class="h-4 w-4 mr-2 text-gray-400" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                Profil
                            </div>
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                <div class="flex items-center">
                                    <svg class="h-4 w-4 mr-2 text-gray-400" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                    </svg>
                                    Keluar
                                </div>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</nav>