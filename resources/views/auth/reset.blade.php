@extends('layout')
@section('title', 'تعيين كلمة المرور · أثر الفريق')
@section('content')
<section class="panel auth-panel">
    <h1>تعيين كلمة المرور</h1>
    <form class="form-stack" method="post" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div><label class="form-label" for="email">البريد الإلكتروني</label><input class="form-control" id="email" name="email" type="email" dir="ltr" value="{{ old('email', request('email')) }}" autocomplete="username" required></div>
        <div><label class="form-label" for="password">كلمة المرور، 10 أحرف على الأقل</label><input class="form-control" id="password" name="password" type="password" dir="ltr" autocomplete="new-password" minlength="10" required></div>
        <div><label class="form-label" for="confirmation">تأكيد كلمة المرور</label><input class="form-control" id="confirmation" name="password_confirmation" type="password" dir="ltr" autocomplete="new-password" minlength="10" required></div>
        <button class="btn btn-orange">حفظ كلمة المرور</button>
    </form>
</section>
@endsection

