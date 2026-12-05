@extends('layout')
@section('title', 'Settings')
@section('content')
<div class="page-head">
  <div>
    <h1>Settings</h1>
    <p class="page-head-sub">School identity, Asia/Dhaka (+06:00) 12-hour AM/PM clock, attendance timing, late-fee policy, and Telegram channels.</p>
  </div>
  <div class="page-actions">
    @if (Route::has('alerts.index'))
      <a class="btn sec" href="{{ route('alerts.index') }}">Telegram Alert Board &rarr;</a>
    @endif
    <a class="btn sec" href="{{ route('students.field_config') }}">Student registration fields by year &rarr;</a>
  </div>
</div>

<div class="card inset-panel" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem">
  <div>
    <strong>Current Local Server Time ({{ \App\Support\SchoolTime::timezone() }}):</strong>
    <span class="tag ok num" style="margin-left:.35rem">{{ now()->format(\App\Support\SchoolTime::is12Hour() ? 'Y-m-d h:i:s A' : 'Y-m-d H:i:s') }}</span>
  </div>
  <span class="mute" style="font-size:.82rem">UTC Offset: {{ now()->format('P') }}</span>
</div>

<form method="post" action="{{ route('settings.update') }}" class="card">
  @csrf
  @foreach ($fields as $key => [$label, $default, $help])
    @php($inputName = str_replace('.', '_', $key))
    <div style="margin-bottom:.85rem">
      <label for="setting_{{ $inputName }}">
        {{ $label }}
        @if ($help)<span class="mute">— {{ $help }}</span>@endif
      </label>

      @if ($key === 'school.timezone')
        <select id="setting_{{ $inputName }}" name="{{ $inputName }}" style="width:100%">
          @foreach ($timezones as $tzKey => $tzLabel)
            <option value="{{ $tzKey }}" @selected($values[$key] === $tzKey)>{{ $tzLabel }}</option>
          @endforeach
        </select>
      @elseif ($key === 'school.time_format')
        <select id="setting_{{ $inputName }}" name="{{ $inputName }}" style="width:100%">
          @foreach ($timeFormats as $fmtKey => $fmtLabel)
            <option value="{{ $fmtKey }}" @selected($values[$key] === $fmtKey)>{{ $fmtLabel }}</option>
          @endforeach
        </select>
      @elseif (in_array($key, ['attendance.start_time', 'attendance.checkout_after'], true))
        <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap">
          <input id="setting_{{ $inputName }}" type="time" name="{{ $inputName }}" value="{{ $values[$key] }}" style="max-width:220px">
          <span class="tag num">Active: {{ \App\Support\SchoolTime::fmt($values[$key]) }}</span>
        </div>
      @else
        <input id="setting_{{ $inputName }}" name="{{ $inputName }}" value="{{ $values[$key] }}" style="width:100%">
      @endif
    </div>
  @endforeach
  <div class="divider"></div>
  <button>Save</button>
</form>
@endsection
