<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ config('app.dir') }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Gamma Dental Radio Scan</title>
    <!-- CSRF Token -->
    <meta name="robots" content="noindex, nofollow">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Gamma Dental Radiology Center">
    <meta property="og:title" content="Gamma Dental Scan - Doctor Portal">
    <meta property="og:description" content="Request dental and maxillofacial scans online and follow your results.">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ url('/landing/og-image.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- Fonts -->
    <meta hid="description" name="description"
        content="Gamma Dental Scan Radiology, We are Spcialist for dental radio scans We care to deliver the most accurate dental scans in Egypt and Middle East">
    <meta hid="keywords" name="keywords"
        content="Gamma, Dental, Radiology, Scan, New Request, Impaction, 3d printing, 3d imaging, 2d printing, 2d imaging">
    <meta hid="author" name="author" content="Gamma Dental Radiology Scan">
    <link rel="manifest" href="{{ url('/dashboard/manifest.webmanifest') }}">
    <meta name="theme-color" content="#1b5e20">
    <link rel="stylesheet" href="{{ asset('fonts/iconsmind.css') }}" />
    <link rel="stylesheet" href="{{ asset('css/lite-green.css') }}?v={{ @filemtime(public_path('css/lite-green.css')) }}" />
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}" />
    <link rel="stylesheet" href="{{ asset('css/print.css') }}?v={{ @filemtime(public_path('css/print.css')) }}" />
    @yield('styles')
    @include('header_Preloader')

</head>

<body>

    <div id="gamma-dental-scan">
        <gamma-dental></gamma-dental>
        @yield('content')
    </div>


    <script>window.GDS = @json(['driveClientId' => config('services.google_drive.client_id'), 'driveFolderId' => config('services.google_drive.folder_id'), 'clinic' => (bool) (config('sync.enabled') && config('sync.role') === 'clinic')]);</script>
    <script>
        // Ph3: installable app + offline reading. Writes are never queued by the browser (see resources/pwa/sw.js).
        if ('serviceWorker' in navigator && location.pathname.indexOf('/dashboard') === 0) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/dashboard/sw.js', { scope: '/dashboard/' }).catch(function () {});
            });
        }
    </script>
    <script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) }}"></script>
    @yield('scripts')
</body>

</html>
