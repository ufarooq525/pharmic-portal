<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Business review · {{ $business['range']->label() }} · {{ \App\Support\Company::get()->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script>
        try { document.documentElement.dataset.theme = localStorage.getItem('pharmic-theme') || 'light' } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="biz-present" data-no-soft>
    <main>
        @include('sales::_business', ['present' => true, 'q' => ['period' => $period->format('Y-m')]])
    </main>
</body>
</html>
