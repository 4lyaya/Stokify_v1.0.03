<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Stokify - @yield('title')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')
</head>

<body class="bg-yellow-50 font-sans antialiased">
    <div class="min-h-screen flex flex-col">
        @include('components.navbar')

        <div class="flex flex-1">
            @include('components.sidebar')

            <main class="flex-1 p-6 overflow-auto">
                @include('components.alert')
                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
</body>

</html>