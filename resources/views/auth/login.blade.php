@extends('layout')
@section('title', 'تسجيل الدخول · أثر الفريق')
@section('content')
<div class="login-shell">
<section class="login-cover">
    <p class="mb-1">أكاديمية Orange للبرمجة</p>
    <h2>مساحة فريقك للتقييم والتطوّر</h2>
    <p class="mb-0">تابع تقييمات المشاريع، واطّلع على تقريرك ورسائل الشكر في مكان واحد.</p>
</section>
<section class="panel auth-panel">
    <h1>تسجيل الدخول</h1>
    <p class="muted">فرع {{ config('orange360.branch') === 'irbid' ? 'إربد' : 'عمّان' }}</p>
    <form class="form-stack" method="post" action="{{ route('login') }}">
        @csrf
        <div><label class="form-label" for="email">البريد الإلكتروني</label><input class="form-control" id="email" name="email" type="email" dir="ltr" value="{{ old('email') }}" autocomplete="username" required autofocus></div>
        <div><label class="form-label" for="password">كلمة المرور</label><input class="form-control" id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required></div>
        <label class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1"> تذكرني</label>
        <button class="btn btn-orange">دخول</button>
        <a href="{{ route('password.request') }}">تفعيل الحساب أو إعادة تعيين كلمة المرور</a>
    </form>
</section>
</div>
@endsection

