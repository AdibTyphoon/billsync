<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#4f46e5">
        <link rel="manifest" href="/manifest.json">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="BillSync">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <link rel="apple-touch-icon" href="/images/icon-192.png">
        <link rel="icon" type="image/png" sizes="192x192" href="/images/icon-192.png">

        <title>BillSync - {{ $title }}</title>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function (error) {
                        console.warn('BillSync offline support could not be enabled.', error);
                    });
                });
            }
        </script>
    </head>
    <body class="flex min-h-screen min-w-0 items-center justify-center overflow-x-clip bg-gray-50 font-sans antialiased pt-[max(2rem,env(safe-area-inset-top))] pb-[max(2rem,env(safe-area-inset-bottom))]">
        <main class="flex min-w-0 flex-col md:flex-row bg-white rounded-[2rem] shadow-2xl overflow-hidden max-w-5xl w-full mx-4 sm:mx-8">
            <div class="md:w-1/2 bg-gradient-to-br from-blue-900 via-blue-800 to-indigo-900 text-white p-12 max-[375px]:p-6 flex flex-col justify-center relative overflow-hidden">
                <div class="relative z-10">
                    <a href="/" class="flex w-fit items-center space-x-2 mb-8">
                        <span aria-hidden="true" class="w-10 h-10 bg-white rounded-lg flex items-center justify-center shadow-lg text-blue-900 font-bold text-xl">B</span>
                        <span class="text-2xl font-bold tracking-tight">BillSync</span>
                    </a>
                    <h1 class="text-4xl lg:text-5xl font-black mb-6 leading-tight">Manage All Your Bills in One Place.</h1>
                    <p class="text-blue-200 text-sm lg:text-base font-medium">A smart centralized utility and subscription management platform.</p>
                </div>
                <div class="absolute -bottom-24 -right-24 w-80 h-80 bg-white opacity-5 rounded-full blur-3xl"></div>
                <div class="absolute -top-12 -left-12 w-48 h-48 bg-blue-500 opacity-20 rounded-full blur-2xl"></div>
            </div>

            <div class="min-w-0 md:w-1/2 p-10 max-[375px]:p-6 lg:p-16 flex flex-col justify-center">
                <h2 class="text-3xl font-bold text-gray-900 mb-2">{{ $title }}</h2>
                <p class="text-gray-500 text-sm mb-10">{{ $description }}</p>

                {{ $slot }}
            </div>
        </main>
    </body>
</html>
