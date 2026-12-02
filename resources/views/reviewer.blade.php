@extends('layout')
@section('title', 'مراجعة هوية المقيّم · أثر الفريق')
@section('content')
<section class="panel">
    <h1>هوية المقيّم</h1>
    <p>التقييم رقم {{ $feedback }} أرسله {{ $identity }}.</p>
    <a href="{{ route('admin') }}">العودة إلى لوحة الإدارة</a>
</section>
@endsection

