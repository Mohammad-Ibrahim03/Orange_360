@extends('layout')
@section('title', 'طلب رابط الحساب · أثر الفريق')
@section('content')
<section class="panel auth-panel">
    <h1>طلب رابط الحساب</h1>
    <p>استخدم بريدك المسجّل لدى أكاديمية Orange.</p>
    <form class="form-stack" method="post" action="{{ route('password.email') }}">
        @csrf
        <div><label class="form-label" for="email">البريد الإلكتروني</label><input class="form-control" id="email" name="email" type="email" dir="ltr" value="{{ old('email') }}" autocomplete="email" required autofocus></div>
        <button class="btn btn-orange">إرسال الرابط</button>
    </form>
</section>
@endsection

