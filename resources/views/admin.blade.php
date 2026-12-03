@extends('layout')
@section('title', 'إدارة الجولة · أثر الفريق')
@section('content')
@php($roles = \App\Services\Access::ROLES)
<header class="workspace-heading"><div><p class="eyebrow mb-1">فرع {{ config('orange360.branch') === 'irbid' ? 'إربد' : 'عمّان' }} · التقييمات والتحليل</p><h1 class="mb-0">إدارة الجولة</h1></div></header>
<nav class="admin-sections" aria-label="أقسام إدارة الجولة">
    @foreach($sections as $key => $label)
        <a href="{{ route('admin', ['section' => $key]) }}" @if($section === $key) aria-current="page" @endif>{{ $label }} @if($key === 'moderation' && ($status['needsReview'] + $status['failed']))<strong>{{ $status['needsReview'] + $status['failed'] }}</strong>@endif</a>
    @endforeach
</nav>
@if($section === 'round')
<section class="dashboard-metrics" aria-label="إحصائيات الفرع">
    @foreach($branchMetrics as $label => $value)
        <div class="metric-card"><span>{{ $label }}</span><strong dir="ltr">{{ $value }}</strong></div>
    @endforeach
</section>
<div data-progress="{{ route('progress') }}" data-initial="{{ json_encode($status) }}">
    @include('partials.admin-progress')
</div>

<section class="panel page-section" id="round-settings">
    <h2>الجولة والعداد</h2>
    <p>الحالة: {{ ['setup' => 'مرحلة الإعداد', 'open' => 'التقييمات مفتوحة', 'closed' => 'التقييمات مغلقة'][$round->status] }}</p>
    @if($round->status !== 'closed' || ! $status['released'])
        <form class="form-stack" method="post" action="{{ route('admin.timer') }}">
            @csrf
            <div>
                <label class="form-label" for="minutes">مدة العداد بالدقائق</label>
                <input class="form-control" type="number" id="minutes" name="minutes" min="1" max="120" value="{{ $round->wait_minutes }}" required aria-describedby="timer-help">
                <div class="form-text" id="timer-help">يبدأ تلقائيًا عند وصول آخر تقييم. إذا عدّلت المدة وهو شغّال يبدأ العد من وقت التعديل.</div>
            </div>
            <button class="btn btn-outline-secondary">حفظ مدة العداد</button>
        </form>
    @endif
    @if($round->status === 'setup')
        <form class="mt-3" method="post" action="{{ route('admin.open') }}">
            @csrf
            <p class="muted mb-2">تُثبّت الفرق والعضويات عند فتح الجولة.</p>
            <button class="btn btn-orange">فتح جولة التقييم</button>
        </form>
    @endif
</section>
@endif

@if($section === 'moderation')
<section class="panel">
    <h2>تقارير تحتاج إجراء</h2>
    <form method="get" action="{{ route('admin') }}" class="table-filters">
        <input type="hidden" name="section" value="moderation">
        <label>اسم الطالب<input class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></label>
        <label>الحالة<select class="form-select" name="status"><option value="">كل الحالات</option>@foreach(['flagged'=>'تحتاج مراجعة','failed'=>'تعذّر التحليل'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
        <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('admin', ['section'=>'moderation']) }}">مسح</a></div>
    </form>
    @if(($flags?->isEmpty() ?? true) && ($failed?->isEmpty() ?? true))<p class="muted mb-0">لا توجد تقارير مطابقة.</p>@endif
    @foreach($failed ?? [] as $report)
        <form class="border-bottom py-3" method="post" action="{{ route('admin.retry', $report->user_id) }}">
            @csrf
            <h3>{{ $report->name }}</h3><p>{{ $report->failure }}</p>
            <button class="btn btn-outline-secondary">إعادة التحليل</button>
        </form>
    @endforeach
    {{ $failed?->links('partials.pagination') }}
    @foreach($flags ?? [] as $item)
        <article class="border-bottom py-3">
            <h3>{{ $item->name }} · تقييم {{ $item->feedback_id }}</h3>
            <blockquote class="preserve">{{ $item->comment }}</blockquote>
            <p class="muted">{{ $item->reason }}</p>
            <form class="form-stack" method="post" action="{{ route('admin.review', $item->feedback_id) }}">
                @csrf
                <div><label class="form-label" for="moderation-{{ $item->feedback_id }}">سبب القرار</label><input class="form-control" id="moderation-{{ $item->feedback_id }}" name="reason" maxlength="500" required></div>
                <div><button class="btn btn-orange" name="decision" value="approved">اعتماد</button> <button class="btn btn-outline-danger" name="decision" value="rejected">استبعاد</button></div>
            </form>
            @if($super)
                <details class="mt-3">
                    <summary>اطّلع على هوية المقيّم</summary>
                    <form class="form-stack mt-2" method="post" action="{{ route('admin.reviewer', $item->feedback_id) }}">
                        @csrf
                        <div><label class="form-label" for="identity-{{ $item->feedback_id }}">سبب الاطلاع</label><input class="form-control" id="identity-{{ $item->feedback_id }}" name="reason" minlength="10" maxlength="500" required></div>
                        <button class="btn btn-outline-secondary">عرض الهوية وتسجيل الاطلاع</button>
                    </form>
                </details>
            @endif
        </article>
    @endforeach
    {{ $flags?->links('partials.pagination') }}
</section>
@endif

@if($section === 'projects')
@php($projectRoles = \App\Services\Evaluation::PROJECT_ROLES)
<section class="panel" id="team-settings">
    <div class="section-head mb-3">
        <h2 class="mb-0">المشاريع والفرق</h2>
        <span class="muted">{{ $projects->count() }} مشاريع · {{ $teams->count() }} فريق</span>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('teams.setup') }}">إدارة الفرق واختيار عدة أعضاء</a>
</section>

    @if($round->status === 'setup')
        <div class="project-setup-steps">
            <section class="panel project-setup-step" id="setup-project">
                <header><span class="step-index" aria-hidden="true">١</span><div><h3>إضافة مشروع</h3><p>أنشئ المشروع أولًا حتى تقدر تضيف الفرق تحته.</p></div></header>
            <form class="project-setup-form" method="post" action="{{ route('admin.projects') }}">
                @csrf
                <div><label class="form-label" for="project-name">اسم المشروع</label><input class="form-control" id="project-name" name="name" maxlength="150" required></div>
                <div><label class="form-label" for="project-description">وصف المشروع <span class="muted">(اختياري)</span></label><textarea class="form-control" id="project-description" name="description" rows="2" maxlength="3000"></textarea></div>
                <button class="btn btn-orange">حفظ المشروع</button>
            </form>
            </section>
            <section class="panel project-setup-step" id="setup-team">
                <header><span class="step-index" aria-hidden="true">٢</span><div><h3>إضافة فريق</h3><p>{{ $projects->isEmpty() ? 'أضف مشروعًا حتى تتفعّل خطوة إضافة فريق.' : 'اختر المشروع والشعبة، ثم سمِّ الفريق.' }}</p></div></header>
            <form class="project-setup-form" method="post" action="{{ route('admin.teams') }}">
                @csrf
                <div><label class="form-label" for="team-project">المشروع</label><select class="form-select" id="team-project" name="project_id" required><option value="">اختر مشروعًا</option>@foreach($projects as $project)<option value="{{ $project->id }}">{{ $project->name }}</option>@endforeach</select></div>
                <div><label class="form-label" for="team-name">اسم الفريق</label><input class="form-control" id="team-name" name="name" maxlength="150" required></div>
                <div><label class="form-label" for="team-class">الشعبة</label><select class="form-select" id="team-class" name="class_name" required><option value="A">A</option><option value="B">B</option></select></div>
                <button class="btn btn-orange" @disabled($projects->isEmpty())>حفظ الفريق</button>
            </form>
            </section>
            <section class="panel project-setup-step" id="setup-member">
                <header><span class="step-index" aria-hidden="true">٣</span><div><h3>ربط عضو بفريق</h3><p>{{ $teams->isEmpty() || $students->isEmpty() ? 'أضف فريقًا وحساب طالب حتى تتفعّل خطوة ربط العضوية.' : 'اختر الفريق والطالب من نفس الشعبة، ثم حدّد دوره بالمشروع.' }}</p></div></header>
            <form class="project-setup-form" method="post" action="{{ route('admin.members') }}">
                @csrf
                <div><label class="form-label" for="member-team">الفريق</label><select class="form-select" id="member-team" name="team_id" required><option value="">اختر فريقًا</option>@foreach($teams as $team)<option value="{{ $team->id }}">{{ $team->project }} · {{ $team->name }} ({{ $team->class_name }})</option>@endforeach</select></div>
                <div><label class="form-label" for="member-student">الطالب</label><select class="form-select" id="member-student" name="user_id" required><option value="">اختر طالبًا</option>@foreach($students as $student)<option value="{{ $student->id }}">{{ $student->name }} ({{ $student->class_name }})</option>@endforeach</select></div>
                <div><label class="form-label" for="member-role">دوره بالمشروع</label><select class="form-select" id="member-role" name="project_role">@foreach($projectRoles as $key => $label)<option value="{{ $key }}" @selected($key === 'developer')>{{ $label }}</option>@endforeach</select></div>
                <button class="btn btn-orange" @disabled($teams->isEmpty() || $students->isEmpty())>حفظ العضوية</button>
            </form>
            </section>
        </div>
    @endif
<section class="panel project-directory" aria-labelledby="project-directory-title">
    <h2 id="project-directory-title">استعراض المشاريع والفرق</h2>
    <form method="get" action="{{ route('admin') }}" class="table-filters">
        <input type="hidden" name="section" value="projects">
        <label>اسم الفريق أو العضو<input class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></label>
        <div><label class="form-label" for="filter-project">المشروع</label><select class="form-select" id="filter-project" name="project"><option value="">كل المشاريع</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((int) ($filters['project'] ?? 0) === $project->id)>{{ $project->name }}</option>@endforeach</select></div>
        <div><label class="form-label" for="filter-class">الشعبة</label><select class="form-select" id="filter-class" name="class"><option value="">كل الشعب</option>@foreach(['A','B'] as $class)<option @selected(($filters['class'] ?? null) === $class) value="{{ $class }}">{{ $class }}</option>@endforeach</select></div>
        <div><label class="form-label" for="filter-role">الدور في الفريق</label><select class="form-select" id="filter-role" name="role"><option value="">كل الأدوار</option>@foreach($projectRoles as $key => $label)<option @selected(($filters['role'] ?? null) === $key) value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        <div class="filter-actions"><button class="btn btn-orange">عرض النتائج</button><a href="{{ route('admin', ['section' => 'projects']) }}">مسح</a></div>
    </form>
</section>
<div class="project-results">
        @forelse($visibleTeams as $projectId => $projectTeams)
            <section class="project-group">
                <header><h2>{{ $projectTeams->first()->project }}</h2>
                @if($projectTeams->first()->project_description)<p class="muted mb-0">{{ $projectTeams->first()->project_description }}</p>@endif</header>
                <div class="team-grid">
                @foreach($projectTeams as $team)
                    @php($roster = $members->get($team->id, collect())->when(!empty($filters['role']), fn ($rows) => $rows->where('project_role', $filters['role'])))
                    <article class="team-card">
                        <header class="section-head"><h3 class="mb-0">{{ $team->name }}</h3><span class="class-label">شعبة {{ $team->class_name }}</span></header>
                        <ul class="team-roster">
                            @forelse($roster as $member)
                                <li>
                                    <span>{{ $member->name }}</span><span class="team-role" dir="ltr">{{ $projectRoles[$member->project_role] }}</span>
                                    @if($round->status === 'setup')
                                        <form class="d-inline" action="{{ route('admin.members.remove', $member->id) }}" method="post">@csrf @method('DELETE')<button class="btn btn-sm btn-link" aria-label="إزالة {{ $member->name }}">إزالة</button></form>
                                    @endif
                                </li>
                            @empty<li>الفريق فارغ.</li>@endforelse
                        </ul>
                    </article>
                @endforeach
                </div>
            </section>
        @empty
            <p class="panel muted">لا توجد فرق مطابقة. @if($projects->isNotEmpty())جرّب تغيير الفلاتر أو إضافة فريق للمشروع.@endif</p>
        @endforelse
</div>
{{ $paginatedTeams->links('partials.pagination') }}
@endif

@if($section === 'accounts')
<section class="panel" id="account-settings">
    <h2>الحسابات <small class="muted">({{ $users->total() }})</small></h2>
    @if($super && $unsentInvites)
        <div class="privacy-note mb-3">
            <div>
                <strong>{{ $unsentInvites }} حساب بانتظار دعوة التفعيل</strong>
                @if($invitationBaseUrl)
                    <p>سنرسل رابط تفعيل منفصل إلى بريد كل حساب مدعو.</p>
                    <form class="mt-2" method="post" action="{{ route('admin.accounts.invite') }}">@csrf<button class="btn btn-orange">إرسال دعوات التفعيل</button></form>
                @else
                    <p>اضبط عنوان الموقع في <code>APP_URL</code> على رابط يمكن للطلاب فتحه لتفعيل الإرسال الجماعي.</p>
                @endif
            </div>
        </div>
    @endif
    <form method="get" action="{{ route('admin') }}" class="table-filters">
        <input type="hidden" name="section" value="accounts">
        <label>الاسم أو البريد<input class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></label>
        <label>الدور<select class="form-select" name="role"><option value="">كل الأدوار</option>@foreach($roles as $key=>$label)<option value="{{ $key }}" @selected(($filters['role'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
        <label>الشعبة<select class="form-select" name="class"><option value="">كل الشعب</option>@foreach(['A','B'] as $class)<option value="{{ $class }}" @selected(($filters['class'] ?? null) === $class)>{{ $class }}</option>@endforeach</select></label>
        <label>الحالة<select class="form-select" name="status"><option value="">كل الحالات</option>@foreach(['active'=>'مفعّل','invited'=>'مدعو','suspended'=>'معلّق'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
        <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('admin', ['section'=>'accounts']) }}">مسح</a></div>
    </form>
    @if($super && $round->status === 'setup')
        <div class="row g-4 mb-4">
            <form class="form-stack col-lg-6" method="post" action="{{ route('admin.accounts') }}">
                @csrf
                <h3>إضافة حساب</h3>
                <div><label class="form-label" for="account-name">الاسم</label><input class="form-control" id="account-name" name="name" maxlength="150" required></div>
                <div><label class="form-label" for="account-email">البريد</label><input class="form-control" id="account-email" name="email" type="email" dir="ltr" required></div>
                <div><label class="form-label" for="account-role">الدور</label><select class="form-select" id="account-role" name="role">@foreach(\Illuminate\Support\Arr::except($roles, ['super_admin']) as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div><label class="form-label" for="account-class">الشعبة، للطلاب والكوتشات</label><select class="form-select" id="account-class" name="class_name"><option value="">بدون شعبة</option><option value="A">A</option><option value="B">B</option></select></div>
                <button class="btn btn-orange">إضافة الحساب</button>
            </form>
            <div class="col-lg-6">
                <form class="form-stack" id="excel-import" method="post" action="{{ route('admin.import.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <h3>استيراد حسابات من Excel</h3>
                    <p class="mb-0">ضع الأعمدة بهذا الترتيب <code dir="ltr">name, email, role, class_name</code>.</p>
                    <p class="mb-0">الأدوار المقبولة <code dir="ltr">student, coach, technical_officer, director, manager</code>.</p>
                    <div><label class="form-label" for="import-file">ملف XLSX أو CSV</label><input class="form-control" type="file" id="import-file" name="file" accept=".xlsx,.csv" required></div>
                    <button class="btn btn-orange">معاينة الحسابات</button>
                </form>
                @if($batches->isNotEmpty())
                    <details class="mt-3"><summary>آخر عمليات الاستيراد</summary>
                        <ul class="mt-2">@foreach($batches as $batch)<li>{{ $batch->filename }} · أضيف {{ $batch->imported_rows }}، تكرر {{ $batch->skipped_rows }}، غير صالح {{ $batch->failed_rows }}</li>@endforeach</ul>
                    </details>
                @endif
            </div>
        </div>
    @elseif($super)
        <p class="muted">استيراد الحسابات من Excel متاح خلال مرحلة الإعداد، قبل فتح جولة التقييم.</p>
    @endif
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th scope="col">الاسم</th><th scope="col">البريد</th><th scope="col">الدور</th><th scope="col">الشعبة</th><th scope="col">الحالة</th>@if($super)<th scope="col">إجراء</th>@endif</tr></thead>
            <tbody>
                @forelse($users as $account)
                    <tr>
                        <th scope="row">{{ $account->name }}</th><td dir="ltr">{{ $account->email }}</td><td>{{ $roles[$account->role] }}</td><td>{{ $account->class_name }}</td>
                        <td>{{ ['active' => 'مفعّل', 'invited' => 'مدعو', 'suspended' => 'معلّق'][$account->status] }}</td>
                        @if($super)
                            <td>@if($account->role !== 'super_admin')
                                <form method="post" action="{{ route('admin.accounts.status', $account) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary" name="action" value="{{ $account->status === 'suspended' ? 'restore' : 'suspend' }}">{{ $account->status === 'suspended' ? 'استعادة' : 'تعليق' }}</button>
                                </form>
                            @endif</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $super ? 6 : 5 }}">لا توجد حسابات مطابقة.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links('partials.pagination') }}
</section>
@endif

@if($section === 'thanks')
<section class="panel" id="thanks-settings">
    <h2>صفحة الشكر</h2>
    <form class="form-stack" method="post" action="{{ route('admin.content') }}">
        @csrf
        <div><label class="form-label" for="thanks-text">نص الشكر</label><textarea class="form-control" id="thanks-text" name="thanks" rows="5" maxlength="4000" required>{{ old('thanks', $content->thanks) }}</textarea></div>
        <button class="btn btn-orange">حفظ صفحة الشكر</button>
    </form>
</section>
@endif
@endsection

