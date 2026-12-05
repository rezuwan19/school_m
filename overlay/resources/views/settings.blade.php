@extends('layout')
@section('title', 'Settings')
@section('content')
<div class="page-head">
  <div>
    <h1>Settings</h1>
    <p class="page-head-sub">School identity, late-fee policy, and billing defaults.</p>
  </div>
  <div class="page-actions">
    <a class="btn sec" href="{{ route('alerts.index') }}">Telegram Alert Board &rarr;</a>
    <a class="btn sec" href="{{ route('students.field_config') }}">Student registration fields by year &rarr;</a>
  </div>
</div>
<form method="post" action="{{ route('settings.update') }}" class="card">
  @csrf
  @foreach ($fields as $key => [$label, $default, $help])
    <div style="margin-bottom:.85rem">
      <label for="setting_{{ str_replace('.', '_', $key) }}">{{ $label }} @if ($help)<span class="mute">— {{ $help }}</span>@endif</label>
      <input id="setting_{{ str_replace('.', '_', $key) }}" name="{{ str_replace('.', '_', $key) }}" value="{{ $values[$key] }}" style="width:100%">
    </div>
  @endforeach
  <div class="divider"></div>
  <button>Save</button>
</form>
@endsection
