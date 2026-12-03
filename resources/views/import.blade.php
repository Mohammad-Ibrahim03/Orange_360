@extends('layout')
@section('title', 'معاينة الاستيراد · أثر الفريق')
@section('content')
<h1>معاينة الاستيراد</h1>
<form method="get" action="{{ route('admin.import.show') }}" class="panel table-filters">
    <label>الاسم أو البريد<input class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></label>
    <label>النتيجة<select class="form-select" name="state"><option value="">كل النتائج</option>@foreach(['new'=>'جاهز للاستيراد','duplicate'=>'بريد مكرر','invalid'=>'بيانات غير صالحة'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['state'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
    <div class="filter-actions"><button class="btn btn-orange">تصفية</button><a href="{{ route('admin.import.show') }}">مسح</a></div>
</form>
<div class="table-responsive my-4">
    <table class="table align-middle">
        <thead><tr><th>الصف</th><th>الاسم</th><th>البريد</th><th>الدور</th><th>الشعبة</th><th>النتيجة</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ $row['line'] }}</td><td>{{ $row['data']['name'] }}</td><td dir="ltr">{{ $row['data']['email'] }}</td>
                    <td>{{ $row['data']['role'] }}</td><td>{{ $row['data']['class_name'] }}</td>
                    <td>{{ ['new' => 'جاهز للاستيراد', 'duplicate' => 'بريد مكرر', 'invalid' => 'بيانات غير صالحة'][$row['state']] }}</td>
                </tr>
            @empty
                <tr><td colspan="6">لا توجد صفوف مطابقة.</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $rows->links('partials.pagination') }}
</div>
<form method="post" action="{{ route('admin.import.commit') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <button class="btn btn-orange" @disabled($total === 0)>تأكيد الاستيراد لكل الصفوف</button>
    <a class="btn btn-outline-secondary" href="{{ $coachImport ? route('coach.workspace') : route('admin', ['section' => 'accounts']) }}">رجوع</a>
</form>
@endsection

