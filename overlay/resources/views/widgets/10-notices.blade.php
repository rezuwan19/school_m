@php($latestNotices = \App\Models\Notice::latestFirst(3))
@if ($latestNotices->isNotEmpty())
<div class="card">
  <div class="card-header">
    <h2>Latest notices</h2>
    <a class="btn sec sm" href="{{ route('notices.index') }}">All notices &rarr;</a>
  </div>
  @foreach ($latestNotices as $n)
    <div class="notice-item">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.4rem;margin-bottom:.2rem">
        <strong>{{ $n->title }}</strong>
        <span class="tag num">{{ $n->published_on->toDateString() }}</span>
      </div>
      <div class="mute">{{ \Illuminate\Support\Str::limit($n->body, 160) }}</div>
    </div>
  @endforeach
</div>
@endif
