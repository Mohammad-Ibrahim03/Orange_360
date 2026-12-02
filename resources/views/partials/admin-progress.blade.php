<section class="panel analysis-panel">
    <div class="section-head mb-2">
        <h2 class="mb-0">حالة معالجة التقارير</h2>
        <span class="badge text-bg-success" data-ai-signal @unless($status['total'] && $status['ready'] + $status['needsReview'] === $status['total']) hidden @endunless role="status">
            {{ $status['needsReview'] ? 'التحليل اكتمل · بقيت المراجعة البشرية' : 'جميع التقارير جاهزة' }}
        </span>
    </div>
    <p data-report-issues class="text-danger" @unless($status['failed'] || $status['needsReview']) hidden @endunless>تحتاج مراجعة: {{ $status['needsReview'] }} · تعذّر تحليلها: {{ $status['failed'] }}</p>
    <div data-result-progress @unless($status['total']) hidden @endunless>
        <p class="progress-tally" aria-live="polite"><strong data-ready-count dir="ltr">{{ $status['ready'] }} / {{ $status['total'] }}</strong><span>تقرير جاهز</span></p>
        <progress class="w-100" max="{{ max(1, $status['total']) }}" value="{{ $status['ready'] }}" aria-label="التقارير الجاهزة"></progress>
    </div>
    @isset($status['batch'])
        <div class="batch-tools">
            @if($status['batch']['canStart'] && auth()->user()->role === 'super_admin')
                <form method="post" action="{{ route('admin.demo.reports') }}">
                    @csrf
                    <button class="btn btn-orange">طلب التقارير</button>
                </form>
            @endif
            @if($status['batch']['startedAt'])
                <p class="mb-0">وقت المعالجة <strong data-batch-elapsed dir="ltr">{{ sprintf('%02d:%02d', intdiv($status['batch']['elapsed'], 60), $status['batch']['elapsed'] % 60) }}</strong></p>
            @endif
            @if($status['batch']['estimatedMinutes'])
                <p class="mb-0 muted">المدة بحسب حدّ الطلبات حوالي {{ $status['batch']['estimatedMinutes'] }} دقائق. قد تزيد حسب استجابة المزوّد والمراجعة.</p>
            @endif
        </div>
    @endisset
    @if($status['releaseAt'] && ! $status['released'])
        <p class="mb-0" data-waiting>فتح النتائج للطلاب خلال <strong dir="ltr" data-clock></strong></p>
        <form class="mt-3" data-release-early method="post" action="{{ route('admin.release') }}" @unless($status['total'] && $status['ready'] === $status['total']) hidden @endunless>
            @csrf
            <button class="btn btn-orange">إنهاء العدّاد ونشر النتائج</button>
        </form>
    @endif
</section>

