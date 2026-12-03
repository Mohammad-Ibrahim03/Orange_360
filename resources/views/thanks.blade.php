@extends('layout')
@section('title', 'شكر لكل المشاركين · أثر الفريق')
@section('content')
<article class="thanks-editorial">
    <header class="thanks-banner" style="--thanks-image: url('{{ asset('images/student-appreciation.webp') }}')">
        <p class="eyebrow">إلى كل من ساهم في رحلة أكاديمية أورنج</p>
        <h1>شكرًا لكم<span>.</span></h1>
    </header>
    <div class="thanks-letter">
        @foreach(preg_split('/\R+/u', trim($content?->thanks ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
        <p class="thanks-signature">أثر الفريق</p>
    </div>
</article>
@endsection

