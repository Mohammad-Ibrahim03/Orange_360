@extends('layout')
@section('content')
<section class="impact-hero impact-editorial">
    <div class="impact-copy">
        <p class="eyebrow">أكاديمية أورنج للبرمجة</p>
        <h1>خلّي تجربتكم<br>تطوّر فريقكم<span>.</span></h1>
        <div class="impact-intro">
            <p class="impact-lead">احكي لزميلك عن موقف اشتغلتوا فيه سوا. شو عمل منيح؟ وشو خطوة ممكن يجرّبها بالمشروع الجاي؟</p>
            <p class="impact-report-note">بعد نشر النتائج، رح تستلم <strong>تقريرك الشخصي</strong> وفيه نقاط قوتك، واقتراحات للتطوير، وشارت يوضّح تقييمك على ستة معايير لكل مشروع.</p>
        </div>
        <div class="impact-actions">
            <a class="btn btn-orange btn-lg" href="{{ auth()->check() ? route('dashboard') : route('login') }}">ادخل إلى مساحتك</a>
            <a class="btn btn-hero-secondary btn-lg" href="{{ route('thanks') }}">
                <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 8.6c0 4-8.8 8.8-8.8 8.8s-8.8-4.8-8.8-8.8A4.5 4.5 0 0 1 12 7.2a4.5 4.5 0 0 1 8.8 1.4Z"/></svg>
                رسالة شكر
            </a>
        </div>
        <div class="privacy-note">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/></svg>
            <div><strong>التقييم سري بين الزملاء</strong><p>زميلك بشوف ملاحظتك من دون اسمك.</p></div>
        </div>
    </div>
    <figure class="impact-photo">
        <img src="{{ asset('images/team-review.webp') }}" alt="طلاب يراجعون مشروع برمجة معًا حول جهاز محمول" width="1254" height="1254" fetchpriority="high">
    </figure>
</section>
@endsection

