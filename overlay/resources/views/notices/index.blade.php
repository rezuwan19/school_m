@extends('layout')
@section('title', 'Notice board')
@section('content')
<div class="page-head">
  <div>
    <h1>Notice board</h1>
    <p class="page-head-sub">School-wide announcements and circulars.</p>
  </div>
</div>

@can('management.settings')
<form method="post" action="{{ route('notices.store') }}" class="card">@csrf
  <h2>New notice</h2>
  <div class="row">
    <div style="flex:3"><label>Title</label><input name="title" required style="width:100%"></div>
    <div><label>Publish date</label><input type="date" name="published_on" value="{{ today()->toDateString() }}" style="width:100%"></div>
  </div>
  <label>Details</label>
  <textarea name="body" rows="3" required style="width:100%"></textarea>
  <div style="margin-top:.65rem">
    <label class="check-label">
      <input type="checkbox" name="send_telegram" value="1" checked>
      <span>Also publish to School Telegram Group</span>
    </label>
  </div>
  <div style="margin-top:.9rem"><button>Publish</button></div>
</form>
@endcan

@forelse ($notices as $n)
<div class="card">
  <div class="card-header">
    <div>
      <h2 style="margin-bottom:.2rem">{{ $n->title }}</h2>
      <span class="tag num">{{ $n->published_on->toDateString() }}</span>
    </div>
    @can('management.settings')
      <form method="post" action="{{ route('notices.destroy', $n) }}" data-confirm="Delete this notice?" data-confirm-title="Delete notice" data-confirm-action="Delete">
        @csrf @method('DELETE')
        <button class="bad-soft sm">Delete</button>
      </form>
    @endcan
  </div>
  <p style="white-space:pre-wrap">{{ $n->body }}</p>
</div>
@empty
<div class="card mute">No notices.</div>
@endforelse
@endsection
