@extends('layout')
@section('title', 'نصائح الكوتش · أثر الفريق')
@section('content')
<header class="workspace-heading"><div><p class="eyebrow mb-1">ملاحظات مباشرة</p><h1 class="mb-0">نصائح الكوتش</h1></div></header>
<div class="message-grid">
    @forelse($notes as $note)
        <article class="message-card">
            <header><span class="person-avatar" aria-hidden="true">{{ mb_substr($note->name, 0, 1) }}</span><div><h2 class="h5 mb-0">{{ $note->name }}</h2><time class="muted">{{ \Illuminate\Support\Carbon::parse($note->created_at)->timezone('Asia/Amman')->format('Y-m-d') }}</time></div></header>
            <p class="preserve mb-0">{{ $note->message }}</p>
        </article>
    @empty
        <p class="panel muted">ما وصلتك نصائح من الكوتش لسه.</p>
    @endforelse
</div>
{{ $notes->links('partials.pagination') }}
@endsection
