<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Safe Cart') — Safe Cart</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body>

<header class="sc-header">
    <div class="container sc-header-inner">
        <div class="sc-header-slot"></div>
        <a class="sc-brand" href="{{ url('/') }}">
            <svg class="sc-brand-logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true">
                <path d="M16 3l10 4v7c0 6.5-4.2 11.6-10 14-5.8-2.4-10-7.5-10-14V7l10-4z" fill="rgba(255,255,255,0.12)" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                <path d="M10 11.5h2.4l1.5 6h6.6l1.1-4.2H14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="14.3" cy="20.6" r="1.2" fill="currentColor"/>
                <circle cx="19.8" cy="20.6" r="1.2" fill="currentColor"/>
            </svg>
            <span>Safe Cart</span>
        </a>
        <div class="sc-header-slot"></div>
    </div>
</header>

@include('partials.sidebar')

<main class="container py-4">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('info'))
        <div class="alert alert-info">{{ session('info') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>

<footer class="sc-footer py-3">
    <div class="container d-flex flex-column flex-md-row justify-content-between gap-2">
        <span><strong class="text-white">Safe Cart</strong> — buy and sell with confidence.</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
