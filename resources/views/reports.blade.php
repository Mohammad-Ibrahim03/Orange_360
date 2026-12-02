@extends('layout')
@section('title', 'الطلاب والتقارير · أثر الفريق')
@section('content')
<header class="workspace-heading"><div><p class="eyebrow mb-1">متابعة الأداء</p><h1 class="mb-0">الطلاب والتقارير</h1></div></header>
@if(! $canRead)<p class="alert alert-info">تفتح التقارير بعد انتهاء فترة الانتظار.</p>@endif
<form method="get" action="{{ route('reports') }}" class="panel table-filters">
    <label>اسم الطالب<input class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></label>
    @can('administration')
        <label>الشعبة<select class="form-select" name="class"><option value="">كل الشعب</option>@foreach(['A','B'] as $group)<option value="{{ $group }}" @selected(($filters['class'] ?? null) === $group)>{{ $group }}</option>@endforeach</select></label>
    @endcan
    <label>المشروع<select class="form-select" name="project"><option value="">كل المشاريع</option>@foreach($projects as $id=>$name)<option value="{{ $id }}" @selected((int) ($filters['project'] ?? 0) === (int) $id)>{{ $name }}</option>@endforeach</select></label>
    @if($canRead)
        <label>حالة التقرير<select class="form-select" name="status"><option value="">كل الحالات</option>@foreach(['ready'=>'جاهز','collecting'=>'جمع التقييمات','queued'=>'بالطابور','running'=>'قيد التحليل','needs_review'=>'قيد المراجعة','failed'=>'تعذّر التحليل'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
    @endif
    <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('reports') }}">مسح</a></div>
</form>
@if($classes)
    <section class="class-results mb-4">
        <h2>نتائج الشعب حسب المشروع</h2>
        <div class="class-results-grid">
        @foreach($classes as $class => $group)
            @foreach($group as $project => $criteria)
                <article class="panel class-result-card">
                    <header><span class="class-label">شعبة {{ $class }}</span><h3>{{ $projects->get($project) }}</h3></header>
                    <dl class="class-chart">
                        @foreach($criteria as $criterion => $score)
                            @php($average = $score['sum'] / $score['count'])
                            <div class="class-chart-row"><dt>{{ \App\Services\Evaluation::CRITERIA[$criterion] }}</dt><dd><progress max="5" value="{{ $average }}" aria-label="{{ \App\Services\Evaluation::CRITERIA[$criterion] }}"></progress><span dir="ltr">{{ number_format($average, 2) }} / 5</span></dd></div>
                        @endforeach
                    </dl>
                </article>
            @endforeach
        @endforeach
        </div>
    </section>
@endif
<div class="panel table-responsive">
    <table class="table align-middle">
        <thead><tr><th scope="col">الطالب</th><th scope="col">الشعبة</th><th scope="col">التقرير</th></tr></thead>
        <tbody>
            @forelse($students as $student)
                @php($status = $reports->get($student->id)?->status)
                <tr>
                    <th scope="row">{{ $student->name }}</th><td>{{ $student->class_name }}</td>
                    <td>
                        @if($status === 'ready')
                            <a class="btn btn-outline-secondary btn-sm" data-report-link href="{{ route('reports.show', $student) }}">عرض تقرير {{ $student->name }}</a>
                        @else
                            {{ match($status) { 'collecting' => 'جاري جمع التقييمات', 'needs_review' => 'قيد المراجعة', 'queued', 'running' => 'قيد التحليل', 'failed' => 'بانتظار إعادة التحليل', default => 'بانتظار النشر' } }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="3">لا توجد حسابات طلاب في نطاقك.</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $students->links('partials.pagination') }}
</div>
@endsection

