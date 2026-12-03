@extends('layout')
@section('title', 'مساحة الكوتش · أثر الفريق')
@section('content')
<header class="section-head mb-4">
    <div><p class="eyebrow mb-1">فرع {{ config('orange360.branch') === 'irbid' ? 'إربد' : 'عمّان' }} · شعبة {{ $coach->class_name }}</p><h1 class="mb-0">مساحة الكوتش</h1></div>
    <a class="btn btn-orange" href="{{ route('teams.setup') }}">إدارة الفرق</a>
</header>
<section class="dashboard-metrics" aria-label="إحصائيات الشعبة">
    @foreach($metrics as $label => $value)
        <div class="metric-card"><span>{{ $label }}</span><strong dir="ltr">{{ $value }}</strong></div>
    @endforeach
</section>
@if($round->status === 'setup')
    <div class="coach-setup-grid mb-4">
        <section class="panel">
            <h2>إضافة طالب</h2>
            <form class="form-stack" method="post" action="{{ route('coach.students') }}">
                @csrf
                <label>اسم الطالب<input class="form-control" name="name" maxlength="150" required></label>
                <label>البريد الإلكتروني<input class="form-control" type="email" name="email" dir="ltr" required></label>
                <button class="btn btn-orange">حفظ الطالب</button>
            </form>
        </section>
        <section class="panel">
            <h2>استيراد Excel</h2>
            <form class="form-stack" method="post" action="{{ route('admin.import.preview') }}" enctype="multipart/form-data">
                @csrf
                <p class="mb-0">يكفي عمودان <code>name</code> و<code>email</code>. تُضاف الحسابات كطلاب في شعبتك.</p>
                <label>ملف XLSX أو CSV<input class="form-control" type="file" name="file" accept=".xlsx,.csv" required></label>
                <button class="btn btn-orange">معاينة الحسابات</button>
            </form>
        </section>
        <section class="panel">
            <h2>إضافة مشروع</h2>
            <form class="form-stack" method="post" action="{{ route('coach.projects') }}">
                @csrf
                <label>اسم المشروع<input class="form-control" name="name" maxlength="150" required></label>
                <label>الوصف الاختياري<textarea class="form-control" name="description" rows="2" maxlength="3000"></textarea></label>
                <button class="btn btn-orange">حفظ المشروع</button>
            </form>
        </section>
    </div>
@else
    <p class="alert alert-info">إعداد الطلاب والمشاريع والفرق يكون قبل فتح الجولة. بإمكانك متابعة الإحصائيات وإرسال نصيحة.</p>
@endif
<section class="panel">
    <h2>طلاب الشعبة</h2>
    <form class="table-filters" method="get" action="{{ route('coach.workspace') }}">
        <label>الاسم أو البريد<input class="form-control" type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
        <div class="filter-actions"><button class="btn btn-orange">بحث</button><a href="{{ route('coach.workspace') }}">مسح</a></div>
    </form>
    <div class="team-grid">
    @forelse($students as $student)
        <article class="team-card">
            <h3>{{ $student->name }}</h3>
            <p class="muted mb-2" dir="ltr">{{ $student->email }}</p>
            <details>
                <summary>كتابة نصيحة للطالب</summary>
                <form class="form-stack mt-3" method="post" action="{{ route('coach.advise', $student) }}">
                    @csrf
                    <label>نصيحة تظهر باسمك<textarea class="form-control" name="message" rows="4" minlength="10" maxlength="3000" required></textarea></label>
                    <button class="btn btn-orange btn-sm">إرسال النصيحة</button>
                </form>
            </details>
        </article>
    @empty
        <p class="muted">لا يوجد طلاب مطابقون.</p>
    @endforelse
    </div>
    {{ $students->links('partials.pagination') }}
</section>
@endsection
