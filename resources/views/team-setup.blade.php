@extends('layout')
@section('title', 'إدارة الفرق · أثر الفريق')
@section('content')
@php($roles = \App\Services\Evaluation::PROJECT_ROLES)
<header class="section-head mb-4">
    <div><p class="eyebrow mb-1">{{ $coach ? 'شعبة '.$class : 'كل الشعب' }}</p><h1 class="mb-0">إدارة الفرق</h1></div>
    @if($round->status === 'setup' && $projects->isNotEmpty())
        <button class="btn btn-orange" type="button" data-open-dialog="create-team">إنشاء فريق</button>
    @endif
</header>

@if($round->status !== 'setup')
    <p class="alert alert-info">يمكن مشاهدة الفرق. إنشاء الفرق وحذفها متاحان قبل فتح جولة التقييم.</p>
@elseif($projects->isEmpty())
    <p class="alert alert-info">يلزم إضافة مشروع قبل إنشاء فريق.
        @unless($coach)<a href="{{ route('admin', ['section' => 'projects']) }}">إضافة مشروع</a>@endunless
    </p>
@endif

<form class="panel table-filters" method="get" action="{{ route('teams.setup') }}">
    <label>اسم الفريق<input class="form-control" type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
    <label>المشروع<select class="form-select" name="project"><option value="">كل المشاريع</option>@foreach($projects as $id=>$name)<option value="{{ $id }}" @selected((int) ($filters['project'] ?? 0) === (int) $id)>{{ $name }}</option>@endforeach</select></label>
    @unless($coach)
        <label>الشعبة<select class="form-select" name="class"><option value="">كل الشعب</option>@foreach(['A','B'] as $group)<option @selected($class===$group)>{{ $group }}</option>@endforeach</select></label>
    @endunless
    <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('teams.setup') }}">مسح</a></div>
</form>

<div class="team-grid">
    @forelse($teams as $team)
        <article class="team-card">
            <header class="section-head"><h2 class="h5 mb-0">{{ $team->name }}</h2><span class="class-label">شعبة {{ $team->class_name }}</span></header>
            <p class="muted my-2">{{ $team->project }}</p>
            <ul class="team-roster">
                @forelse($members->get($team->id, collect()) as $member)
                    <li><span>{{ $member->name }}</span><span class="team-role" dir="ltr">{{ $roles[$member->project_role] }}</span></li>
                @empty<li class="muted">الفريق بلا أعضاء حاليًا.</li>@endforelse
            </ul>
            @if($round->status === 'setup')
                <button class="btn btn-outline-danger btn-sm mt-3" type="button" data-open-dialog="delete-team" data-team-action="{{ route('teams.setup.destroy', $team->id) }}" data-team-name="{{ $team->name }}">حذف الفريق</button>
            @endif
        </article>
    @empty
        <p class="panel muted">لا توجد فرق مطابقة.</p>
    @endforelse
</div>
{{ $teams->links('partials.pagination') }}

@if($round->status === 'setup' && $projects->isNotEmpty())
    <dialog id="create-team" class="team-dialog" aria-labelledby="create-team-title" @if($errors->any()) data-reopen-dialog @endif>
        <div class="section-head mb-3"><h2 class="mb-0" id="create-team-title">إنشاء فريق</h2><button class="btn btn-outline-secondary btn-sm" type="button" data-close-dialog>إغلاق</button></div>
        @if($errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        <form class="form-stack" method="post" action="{{ route('teams.setup.store') }}" data-team-form>
            @csrf
            <label>اسم الفريق<input class="form-control" name="name" required maxlength="150" value="{{ old('name') }}"></label>
            <label>المشروع<select class="form-select" name="project_id" required><option value="">اختر مشروعًا</option>@foreach($projects as $id=>$name)<option value="{{ $id }}" @selected((int) old('project_id', $filters['project'] ?? 0)===(int) $id)>{{ $name }}</option>@endforeach</select></label>
            @unless($coach)
                <label>الشعبة<select class="form-select" name="class_name" data-team-class required><option value="">اختر شعبة</option>@foreach(['A','B'] as $group)<option @selected(old('class_name', $class)===$group)>{{ $group }}</option>@endforeach</select></label>
            @endunless
            <label for="team-students">أعضاء الفريق</label>
            <input class="form-control" type="search" data-roster-search placeholder="ابحث باسم الطالب" aria-label="ابحث في طلاب الفريق">
            <div class="team-picklist" id="team-students" role="group" aria-label="أعضاء الفريق">
                @forelse($students as $student)
                    <label data-student-row data-class="{{ $student->class_name }}">
                        <input class="form-check-input" type="checkbox" name="students[]" value="{{ $student->id }}" @checked(in_array($student->id, array_map('intval', old('students', [])), true))>
                        <span>{{ $student->name }} <small class="muted">· {{ $student->class_name }}</small></span>
                    </label>
                @empty<p class="muted mb-0">أضف حسابات الطلاب أولًا.</p>@endforelse
            </div>
            <div class="row g-2">
                @foreach(['scrum_master' => 'Scrum Master', 'product_owner' => 'Product Owner'] as $name=>$title)
                    <label class="col-md-6">{{ $title }}
                        <select class="form-select" name="{{ $name }}" data-roster-role>
                            <option value="">اختياري</option>
                            @foreach($students as $student)
                                <option value="{{ $student->id }}" @selected((int) old($name) === $student->id)>{{ $student->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            <p class="muted mb-0">الأعضاء بدون دور خاص يُسجَّلون كـ Developer.</p>
            <button class="btn btn-orange">حفظ الفريق</button>
        </form>
    </dialog>
    <dialog id="delete-team" class="team-dialog" aria-labelledby="delete-team-title">
        <h2 id="delete-team-title">حذف الفريق</h2>
        <p>سيُحذف فريق <strong data-delete-team-name></strong> من المشروع وتزول عضوياته. تظل حسابات الطلاب متاحة لاختيارهم في فرق أخرى.</p>
        <form class="filter-actions" method="post" data-delete-team-form>
            @csrf
            @method('DELETE')
            <button class="btn btn-danger">تأكيد الحذف</button>
            <button class="btn btn-outline-secondary" type="button" data-close-dialog>إلغاء</button>
        </form>
    </dialog>
@endif
@endsection

