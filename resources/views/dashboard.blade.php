@extends('layout')
@section('title', 'المساحة الشخصية · أثر الفريق')
@section('content')
@php($user = auth()->user())
<div class="workspace-heading">
    <div>
        <p class="eyebrow mb-1">{{ \App\Services\Access::ROLES[$user->role] }}</p>
        <h1 class="mb-0">أهلًا، {{ $user->name }}</h1>
    </div>
</div>

@if($user->role === 'coach' || $inboxCount !== null || ($user->role === 'student' && $tasks->isNotEmpty()))
    <div class="dashboard-metrics">
        @if($user->role === 'student')
            <div class="metric-card"><span>التقييمات التي أرسلتها</span><strong>{{ $tasks->whereNotNull('feedback_id')->count() }}</strong></div>
            <div class="metric-card"><span>التقييمات المتبقية</span><strong>{{ $tasks->whereNull('feedback_id')->count() }}</strong></div>
            <div class="metric-card"><span>المشاريع</span><strong>{{ $tasks->unique('project')->count() }}</strong></div>
        @endif
        @if($user->role === 'coach')
            <a class="metric-card" href="{{ route('reports') }}"><span>طلاب شعبة {{ $user->class_name }}</span><strong>{{ $classCount }}</strong><small>عرض الطلاب والتقارير</small></a>
        @endif
        @if($inboxCount !== null)
            <a class="metric-card" href="{{ route('appreciation') }}"><span>رسائل الشكر الواردة</span><strong>{{ $inboxCount }}</strong><small>فتح صندوق الوارد</small></a>
        @endif
    </div>
@endif

@if($user->role === 'student' || \App\Services\Access::leads($user))
<div data-progress="{{ route('progress') }}" data-initial="{{ json_encode($status) }}">
    @if($user->role === 'student')
        @if($round->status === 'setup')
            <section class="panel"><h2>التقييمات</h2><p class="mb-0">ستظهر قائمة التقييمات عند فتح الجولة.</p></section>
        @elseif($round->status === 'open')
            <section class="panel">
                <div class="section-head mb-3">
                    <h2 class="mb-0">تقييم زملاء الفريق</h2>
                    <span>{{ $tasks->whereNotNull('feedback_id')->count() }} / {{ $tasks->count() }} مرسلة</span>
                </div>
                <div class="privacy-note">
                    <div><strong>تقييمك سري بين الزملاء</strong><p>الهدف تساعد زميلك يعرف نقاط قوته ويجرّب طريقة يطوّر فيها شغله. اذكر موقفًا من المشروع واقترح خطوة عملية، وتجنّب كتابة أسماء داخل التعليق. اسمك ما بظهر لزميلك.</p></div>
                </div>
                <form class="table-filters" method="get" action="{{ route('dashboard') }}">
                    <label>اسم الزميل<input class="form-control" name="q" type="search" value="{{ $taskFilters['q'] ?? '' }}"></label>
                    <label>المشروع<select class="form-select" name="project"><option value="">كل المشاريع</option>@foreach($tasks->pluck('project', 'project_id') as $id=>$name)<option value="{{ $id }}" @selected((int) ($taskFilters['project'] ?? 0) === (int) $id)>{{ $name }}</option>@endforeach</select></label>
                    <label>الحالة<select class="form-select" name="status"><option value="">كل الحالات</option><option value="pending" @selected(($taskFilters['status'] ?? null) === 'pending')>متبقي</option><option value="sent" @selected(($taskFilters['status'] ?? null) === 'sent')>تم الإرسال</option></select></label>
                    <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('dashboard') }}">مسح</a></div>
                </form>
                <div class="task-list">
                    @forelse($visibleTasks as $task)
                        <details @if((int) session('failedAssignment') === $task->id) open @endif>
                            <summary>{{ $task->name }} · {{ $task->project }} @if($task->feedback_id)<span class="ms-2 text-success">تم الإرسال</span>@endif</summary>
                            @unless($task->feedback_id)
                                <form class="form-stack" method="post" action="{{ route('feedback.submit', $task->id) }}">
                                    @csrf
                                    <p class="mb-0 muted">{{ $task->team }} · ١ منخفض، ٥ مرتفع</p>
                                    <div class="score-grid">
                                        @foreach(\App\Services\Evaluation::CRITERIA as $key => $criterion)
                                            <div>
                                                <label class="form-label" for="s-{{ $task->id }}-{{ $key }}">{{ $criterion }}</label>
                                                <select class="form-select" id="s-{{ $task->id }}-{{ $key }}" name="scores[{{ $key }}]" required>
                                                    <option value="">اختر علامة</option>
                                                    @for($score = 1; $score <= 5; $score++)
                                                        <option value="{{ $score }}" @selected((int) session('failedAssignment') === $task->id && (int) old('scores.'.$key) === $score)>{{ $score }}</option>
                                                    @endfor
                                                </select>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div>
                                        <label class="form-label" for="c-{{ $task->id }}">تعليق عن تجربة العمل</label>
                                        <textarea class="form-control" id="c-{{ $task->id }}" name="comment" rows="3" minlength="10" maxlength="2000" required>{{ (int) session('failedAssignment') === $task->id ? old('comment') : '' }}</textarea>
                                    </div>
                                    <button class="btn btn-orange">إرسال التقييم</button>
                                </form>
                            @endunless
                        </details>
                    @empty
                        <p class="mb-0">لا توجد تقييمات مطابقة.</p>
                    @endforelse
                </div>
            </section>
        @else
            @php($remaining = max(0, $status['releaseAt'] - $status['serverTime']))
            <section class="panel waiting-panel text-center">
                <div data-waiting @if($status['released']) hidden @endif>
                    <p class="eyebrow mb-1">انتهت الجولة · النشر مقفل</p>
                    <h2>خلصت جولة التقييم</h2>
                    @if($status['releaseAt'])
                        <div class="timer-face" data-timer-face>
                            <span class="countdown" dir="ltr" data-clock aria-label="الوقت المتبقي">{{ sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) }}</span>
                            <small>حتى فتح النتائج</small>
                        </div>
                    @else
                        <p class="muted">سيظهر وقت النشر هنا عند بدء تجهيز التقارير.</p>
                    @endif
                    <p class="mx-auto mt-3" style="max-width: 48ch">خلال هالدقايق، تذكّر زميل ساعدك تفهم فكرة أو تتجاوز مشكلة، ولحظة ساعدت فيها حدا من فريقك. شكرًا على الوقت والجهد اللي شاركتوه مع بعض.</p>
                </div>
                <p class="preserve">{{ $thanks }}</p>
                <div data-result-progress @unless($status['total']) hidden @endunless>
                    <h2>حالة النتائج</h2>
                    <p class="progress-tally justify-content-center"><strong data-ready-count dir="ltr">{{ $status['ready'] }} / {{ $status['total'] }}</strong><span>تقرير جاهز</span></p>
                    <progress class="student-progress" aria-label="التقارير الجاهزة" max="{{ max(1, $status['total']) }}" value="{{ $status['ready'] }}"></progress>
                </div>
                <div class="mt-3" data-own-ready @unless($status['ownReady']) hidden @endunless>
                    <a class="btn btn-orange" href="{{ route('reports.show', $user) }}">شوف تقريرك</a>
                </div>
            </section>
        @endif
    @else
        @include('partials.admin-progress')
    @endif
</div>
@endif
@endsection

