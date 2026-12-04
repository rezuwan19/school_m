@extends('layout')
@section('title', 'Update finished')
@section('content')
<div class="card">
  <div class="card-header">
    <div>
      <span class="tag {{ $ok ? 'ok' : 'warn' }}" style="margin-bottom:.5rem">{{ $ok ? 'Completed' : 'Attention required' }}</span>
      <h1>{{ $ok ? 'Update complete' : 'Files installed, but the database step had a problem' }}</h1>
    </div>
  </div>
  <p class="num"><strong>{{ $res['name'] }}</strong>: v{{ $res['from'] }} &rarr; <strong>v{{ $res['to'] }}</strong> ({{ $res['files'] }} files)</p>
  <pre class="code-log">{{ $output }}</pre>
  @unless ($ok)
    <div class="err" role="alert">The database migration failed. You can go back to the previous version from the Update page.</div>
  @endunless
  <div style="margin-top:1rem">
    <a class="btn" href="{{ route('update.index') }}">Back to the Update page</a>
  </div>
</div>
@endsection
