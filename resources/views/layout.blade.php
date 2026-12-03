<!doctype html>
<html lang="ar" dir="rtl" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title>@yield('title', 'أثر الفريق')</title>
    <link rel="icon" href="{{ asset('impact-mark.svg') }}" type="image/svg+xml">
    <script>
        try {
            document.documentElement.dataset.bsTheme = localStorage.getItem('orange-theme') ??
                (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @class(['workspace-body' => auth()->check()])>
<header class="site-nav">
    <div class="container-xxl site-nav-inner">
        <a class="brand" href="{{ route('home') }}"><img src="{{ asset('impact-mark.svg') }}" width="43" height="43" alt=""><span>أثر <strong>الفريق</strong></span></a>
        <button class="icon-button nav-menu-toggle" type="button" aria-controls="main-menu" aria-expanded="false" aria-label="فتح القائمة" data-menu-toggle>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <nav class="main-menu" id="main-menu" aria-label="التنقل الرئيسي">
            @auth
                @php($viewer = auth()->user())
                <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>نظرة عامة</a>
                @if($viewer->role === 'coach')
                    <a href="{{ route('coach.workspace') }}" @if(request()->routeIs('coach.workspace')) aria-current="page" @endif>مساحة الكوتش</a>
                @elseif($viewer->role === 'student')
                    <a href="{{ route('coach.advice') }}" @if(request()->routeIs('coach.advice')) aria-current="page" @endif>نصائح الكوتش</a>
                @endif
                @if($viewer->role !== 'super_admin')
                    <a href="{{ route('appreciation') }}" @if(request()->routeIs('appreciation')) aria-current="page" @endif>رسائل الشكر</a>
                @endif
                @if(\App\Services\Access::leads($viewer) || $viewer->role === 'coach')
                    <a href="{{ route('reports') }}" @if(request()->routeIs('reports*')) aria-current="page" @endif>الطلاب والتقارير</a>
                    <a href="{{ route('teams.setup') }}" @if(request()->routeIs('teams.setup')) aria-current="page" @endif>الفرق</a>
                @endif
                @can('administration')
                    <a href="{{ route('admin') }}" @if(request()->routeIs('admin*')) aria-current="page" @endif>إدارة الجولة</a>
                @endcan
            @endauth
            <a href="{{ route('thanks') }}" @if(request()->routeIs('thanks')) aria-current="page" @endif>صفحة الشكر</a>
            @if(config('orange360.irbid_database'))
                <a href="{{ route(auth()->check() ? 'dashboard' : 'login', ['academy' => config('orange360.branch') === 'irbid' ? 'amman' : 'irbid']) }}">
                    تبديل إلى {{ config('orange360.branch') === 'irbid' ? 'عمّان' : 'إربد' }}
                </a>
            @endif
        </nav>
        <div class="nav-actions">
            <button type="button" class="icon-button" data-theme-toggle aria-pressed="false" aria-label="المظهر الداكن" title="المظهر الداكن">
                <svg class="theme-moon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.9 13.35A9 9 0 0 1 10.65 3.1 9 9 0 1 0 20.9 13.35Z"/></svg>
                <svg class="theme-sun" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.4 1.4m11.2 11.2L19 19M5 19l1.4-1.4M17.6 6.4 19 5"/></svg>
            </button>
            @auth
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-outline-secondary btn-sm">خروج</button></form>
            @else
                <a class="btn btn-orange btn-sm" href="{{ route('login') }}">تسجيل الدخول</a>
            @endauth
        </div>
    </div>
</header>
<main class="container-xxl page-shell" id="main">
    @if(session('notice'))
        <p class="alert alert-success" role="status">{{ session('notice') }}</p>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
<div class="navigation-skeleton" data-navigation-skeleton hidden aria-hidden="true">
    <div class="container-xxl page-shell skeleton-stack">
        <span class="skeleton-line short"></span><span class="skeleton-line medium"></span>
        <div class="skeleton-card"><span class="skeleton-line medium"></span><span class="skeleton-line"></span><span class="skeleton-line"></span></div>
    </div>
</div>
</body>
</html>

