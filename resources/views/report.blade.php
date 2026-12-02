@extends('layout')
@section('title', 'تقرير الطالب · أثر الفريق')
@section('content')
<p class="eyebrow mb-1">تقرير التقييم</p>
<h1 class="mb-4">{{ $student->name }}</h1>
@if($analysis)
    <section class="panel">
        <h2>ملخص الأداء عبر المشاريع</h2>
        <p class="preserve">{{ $analysis['summary'] }}</p>
        <div class="row g-3">
            @foreach(['strengths' => 'نقاط القوة', 'improvements' => 'فرص التطوير'] as $key => $title)
                <div class="col-md-6">
                    <h3>{{ $title }}</h3>
                    <ul class="mb-0">@forelse($analysis[$key] as $item)<li>{{ $item }}</li>@empty<li>الملاحظات المتاحة محدودة.</li>@endforelse</ul>
                </div>
            @endforeach
        </div>
    </section>
    @foreach($statistics as $project => $criteria)
        <section class="panel">
            <h2>{{ $projects->get($project) }}</h2>
            <div class="report-scores">
            @include('partials.radar', ['criteria' => $criteria])
            <dl class="score-grid mb-0">
                @foreach($criteria as $criterion => $score)
                    <div>
                        <dt>{{ \App\Services\Evaluation::CRITERIA[$criterion] }}</dt>
                        <dd dir="ltr">{{ number_format($score['sum'] / $score['count'], 2) }} / 5 <small>({{ $score['count'] }})</small></dd>
                    </div>
                @endforeach
            </dl>
            </div>
        </section>
    @endforeach
    @if($comments)
        <section class="panel">
            <h2>ملاحظات الفريق</h2>
            <form class="table-filters" method="get" action="{{ route('reports.show', $student) }}">
                <label>المشروع<select class="form-select" name="project"><option value="">كل المشاريع</option>@foreach($statistics as $id=>$unused)<option value="{{ $id }}" @selected((int) ($pointFilters['project'] ?? 0) === (int) $id)>{{ $projects->get($id) }}</option>@endforeach</select></label>
                <label>ظهورها في الملخص<select class="form-select" name="cited"><option value="">كل الملاحظات</option><option value="1" @selected(!empty($pointFilters['cited']))>وردت في الملخص</option></select></label>
                <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('reports.show', $student) }}">مسح</a></div>
            </form>
            @forelse($comments as $comment)
                <blockquote class="border-bottom py-2 mb-0">
                    <p class="preserve mb-1">{{ $comment->comment }}</p>
                    <footer class="muted">{{ $comment->project }} @if($comment->cited) · وردت في ملخص التحليل @endif</footer>
                </blockquote>
            @empty
                <p class="mb-0 muted">لا توجد ملاحظات مطابقة.</p>
            @endforelse
            {{ $comments->links('partials.pagination') }}
        </section>
    @endif
@else
    <section class="panel" role="status">
        <h2>التقرير قيد التجهيز</h2>
        <p>رح تظهر الملاحظات والشارت بعد اكتمال معالجة التقرير.</p>
        <div class="skeleton-stack" aria-hidden="true"><span class="skeleton-line medium"></span><span class="skeleton-line"></span><span class="skeleton-line medium"></span></div>
    </section>
@endif
@endsection

