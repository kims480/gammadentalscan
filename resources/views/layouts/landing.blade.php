<!doctype html>
<html lang="en" dir="ltr" class="no-js">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Gamma Dental Radiology Center | Dental &amp; Maxillofacial Scans')</title>
    <meta name="description"
        content="@yield('description', 'Gamma Dental Radiology Center - specialists in dental and maxillofacial imaging. Digital panoramic, cephalometric, 3D CBCT, 3D printing and implant planning for dentists in Egypt and the Middle East.')">
    <meta name="keywords"
        content="Gamma, Dental, Radiology, CBCT, 3D imaging, 2D imaging, panoramic, cephalometric, 3D printing, implant planning, impaction, TMJ, Egypt, Middle East, مركز جاما, أشعة الأسنان">
    <meta name="author" content="Gamma Dental Radiology Center">
    <meta name="theme-color" content="#06120a">
    <link rel="canonical" href="{{ url('/') }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Gamma Dental Scan">
    <meta property="og:title" content="Gamma Dental Radiology Center">
    <meta property="og:description"
        content="Precise dental and maxillofacial imaging for dentists: 2D, 3D CBCT, 3D printing and implant planning. Request scans and receive results online.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ url('/landing/logo.svg') }}">
    <meta name="twitter:card" content="summary">

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&family=Inter:wght@400;500;600;700;800&display=swap">

    <script>
        (function () {
            var d = document.documentElement, l = 'en';
            try { l = localStorage.getItem('gamma_lang') || 'en'; } catch (e) {}
            if (l !== 'ar') l = 'en';
            d.className = 'js';
            d.lang = l; d.dir = l === 'ar' ? 'rtl' : 'ltr';
            setTimeout(function () { if (!d.classList.contains('ready')) d.classList.add('rv-all'); }, 5000);
        })();
    </script>
    <link rel="stylesheet" href="/landing/landing.css?v={{ @filemtime(public_path('landing/landing.css')) }}">
    <noscript><style>.reveal{opacity:1!important;translate:none!important}</style></noscript>
    @stack('head')
</head>

<body>
    <a class="skip" href="#main" data-i18n="nav.skip">Skip to content</a>
    @yield('content')

    <script src="/landing/i18n.js?v={{ @filemtime(public_path('landing/i18n.js')) }}"></script>
    <script src="/landing/vendor/three.min.js" defer></script>
    <script src="/landing/landing.js?v={{ @filemtime(public_path('landing/landing.js')) }}" defer></script>
</body>

</html>
