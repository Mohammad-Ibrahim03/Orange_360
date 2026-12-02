@extends('layout')
@section('title', 'رسائل الشكر · أثر الفريق')
@section('content')
<header class="workspace-heading"><div><p class="eyebrow mb-1">التقدير</p><h1 class="mb-0">رسائل الشكر</h1></div></header>
@if(auth()->user()->role === 'student')
    <dialog class="thanks-disclosure" data-thanks-disclosure="{{ auth()->id() }}" aria-labelledby="thanks-disclosure-title" aria-describedby="thanks-disclosure-text">
        <div class="thanks-disclosure-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 4 3 20h18L12 4Z"/><path d="M12 10v4m0 3h.01"/>
            </svg>
        </div>
        <h2 id="thanks-disclosure-title">اسمك رح يظهر مع رسالة الشكر</h2>
        <p id="thanks-disclosure-text">الشخص اللي بتختاره رح يشوف <strong>اسمك والرسالة اللي كتبتها</strong> في صندوقه الخاص.</p>
        <form method="dialog">
            <button class="btn btn-orange" value="acknowledged" autofocus>فهمت، متابعة</button>
        </form>
    </dialog>
    <section class="panel">
        <h2>اشكر شخصًا ساندك</h2>
        <p id="thanks-privacy">رح يظهر اسمك للمستلم مع الرسالة. بتوصل الرسالة لصندوقه الخاص.</p>
        <form class="form-stack" method="post" action="{{ route('appreciation.send') }}" aria-describedby="thanks-privacy">
            @csrf
            <div>
                <label class="form-label" for="recipient">المستلم</label>
                <select class="form-select" id="recipient" name="recipient_id" required>
                    <option value="">اختر المستلم</option>
                    @foreach($recipients as $recipient)
                        <option value="{{ $recipient->id }}" @selected((int) old('recipient_id') === $recipient->id)>{{ $recipient->name }} · {{ \App\Services\Access::ROLES[$recipient->role] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="message">رسالتك</label>
                <textarea class="form-control" id="message" name="message" rows="5" minlength="5" maxlength="2000" required>{{ old('message') }}</textarea>
            </div>
            <button class="btn btn-orange">إرسال الشكر</button>
        </form>
    </section>
@else
    <section>
        <div class="section-head inbox-heading"><h2 class="mb-0">صندوق الوارد</h2><span class="muted">{{ $inbox->total() }} رسالة</span></div>
        <form class="panel table-filters" method="get" action="{{ route('appreciation') }}">
            <label>اسم المرسل أو كلمة من الرسالة<input class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></label>
            <div class="filter-actions"><button class="btn btn-orange">بحث</button><a href="{{ route('appreciation') }}">مسح</a></div>
        </form>
        <div class="message-grid">
        @forelse($inbox as $message)
            <article class="message-card">
                <header><span class="person-avatar" aria-hidden="true">{{ mb_substr($message->name, 0, 1) }}</span><div><h3 class="mb-0">{{ $message->name }}</h3><time class="muted" datetime="{{ \Illuminate\Support\Carbon::parse($message->created_at)->toAtomString() }}">{{ \Illuminate\Support\Carbon::parse($message->created_at)->timezone('Asia/Amman')->format('Y-m-d') }}</time></div></header>
                <p class="preserve mb-0">{{ $message->message }}</p>
            </article>
        @empty
            <p class="panel mb-0 muted">{{ empty($filters['q']) ? 'ما وصلتك رسائل بعد.' : 'ما في رسائل تطابق البحث.' }}</p>
        @endforelse
        </div>
        {{ $inbox->links('partials.pagination') }}
    </section>
@endif
@endsection

