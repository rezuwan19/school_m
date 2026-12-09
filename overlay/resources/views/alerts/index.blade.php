@extends('layout')
@section('title', 'Telegram Alert Board')
@section('content')
<div class="page-head">
  <div>
    <h1>Telegram Alert Board</h1>
    <p class="page-head-sub">Real-time Principal/Headmaster attendance alerts, end-of-day absent reports, and School Notice Group broadcasts.</p>
  </div>
  <div class="page-actions">
    @can('management.settings')
      <a class="btn sec" href="{{ route('settings.edit') }}">Configure Bot &amp; Chat IDs</a>
    @endcan
  </div>
</div>

<div class="grid grid-3" style="margin-bottom:1rem">
  <div class="card">
    <span class="eyebrow">Shared Bot</span>
    <h3 style="margin-top:.2rem">Telegram Bot Token</h3>
    <div style="margin-top:.5rem">
      <span class="tag {{ $configured['bot_token'] ? 'ok' : 'bad' }}">{{ $configured['bot_token'] ? 'Configured' : 'Not set' }}</span>
    </div>
  </div>

  <div class="card">
    <span class="eyebrow">Channel 1</span>
    <h3 style="margin-top:.2rem">Principal / Headmaster Chat</h3>
    <div style="margin-top:.5rem;display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
      <span class="tag {{ $configured['principal_chat_id'] !== '' ? 'ok' : 'warn' }}">{{ $configured['principal_chat_id'] !== '' ? $configured['principal_chat_id'] : 'Not set' }}</span>
      <form method="post" action="{{ route('alerts.test') }}" class="inline">
        @csrf
        <input type="hidden" name="target" value="principal">
        <button type="submit" class="sec sm" @disabled(! $configured['bot_token'] || $configured['principal_chat_id'] === '')>Send Test</button>
      </form>
    </div>
  </div>

  <div class="card">
    <span class="eyebrow">Channel 2</span>
    <h3 style="margin-top:.2rem">School Notice Group</h3>
    <div style="margin-top:.5rem;display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
      <span class="tag {{ $configured['notice_chat_id'] !== '' ? 'ok' : 'warn' }}">{{ $configured['notice_chat_id'] !== '' ? $configured['notice_chat_id'] : 'Not set' }}</span>
      <form method="post" action="{{ route('alerts.test') }}" class="inline">
        @csrf
        <input type="hidden" name="target" value="notice">
        <button type="submit" class="sec sm" @disabled(! $configured['bot_token'] || $configured['notice_chat_id'] === '')>Send Test</button>
      </form>
    </div>
  </div>
</div>

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <div>
      <span class="eyebrow">Alert Variations</span>
      <h2>Telegram Attendance Scope (Teachers / Students / Both)</h2>
      <p class="mute" style="margin-top:.15rem">Choose whether to send Teacher alerts, Student alerts, or Both for real-time scans and scheduled daily summaries.</p>
    </div>
  </div>
  <form method="post" action="{{ route('alerts.preferences') }}" class="row" style="align-items:end">
    @csrf
    <div>
      <label for="tg_realtime_scope">Real-Time Check-In / Check-Out Alerts</label>
      <select id="tg_realtime_scope" name="realtime_scope" style="width:100%">
        @foreach ($realtimeScopes as $rk => $rl)
          <option value="{{ $rk }}" @selected($realtimeScope === $rk)>{{ $rl }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="tg_summary_scope">Default Daily Summary (17:00 Scheduled)</label>
      <select id="tg_summary_scope" name="summary_scope" style="width:100%">
        @foreach ($summaryScopes as $sk => $sl)
          <option value="{{ $sk }}" @selected($summaryScope === $sk)>{{ $sl }}</option>
        @endforeach
      </select>
    </div>
    <div class="fit">
      <button type="submit">Save Variations</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2>Daily Attendance &amp; Absent Summary — <span class="num">{{ $date }}</span></h2>
      <p class="mute" style="margin-top:.15rem">Preview or send <strong>Teachers Only</strong>, <strong>Students Only</strong>, or <strong>Both</strong> right now.</p>
    </div>
    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
      <form method="get" action="{{ route('alerts.index') }}" class="inline" style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
        <input type="date" name="date" value="{{ $date }}">
        <select name="scope">
          @foreach ($summaryScopes as $sk => $sl)
            <option value="{{ $sk }}" @selected($previewScope === $sk)>{{ $sl }}</option>
          @endforeach
        </select>
        <button type="submit" class="sec sm">Preview</button>
      </form>
      <form method="post" action="{{ route('alerts.send_summary') }}" class="inline">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="scope" value="{{ $previewScope }}">
        <button type="submit" @disabled(! $configured['bot_token'] || $configured['principal_chat_id'] === '')>Send ({{ $summaryScopes[$previewScope] ?? 'Both' }})</button>
      </form>
    </div>
  </div>

  <div class="grid grid-3" style="margin-bottom:1rem">
    <div class="inset-panel">
      <div class="mute" style="font-size:.8rem">Students Attended</div>
      <div style="font-size:1.35rem;font-weight:700" class="num">{{ $summary['students_attended'] }} / {{ $summary['students_total'] }} ({{ $summary['students_pct'] }}%)</div>
      <div class="mute" style="font-size:.78rem">Present: {{ $summary['students_present'] }} · Late: {{ $summary['students_late'] }} · Absent: {{ $summary['students_absent'] }}</div>
    </div>
    <div class="inset-panel">
      <div class="mute" style="font-size:.8rem">Teachers Signed In</div>
      <div style="font-size:1.35rem;font-weight:700" class="num">{{ count($summary['teachers_present']) }} / {{ $summary['teachers_total'] }}</div>
      <div class="mute" style="font-size:.78rem">Absent: {{ count($summary['teachers_absent']) }}</div>
    </div>
    <div class="inset-panel">
      <div class="mute" style="font-size:.8rem">Absent Students</div>
      <div style="font-size:1.35rem;font-weight:700" class="num">{{ count($summary['absent_students']) }}</div>
      <div class="mute" style="font-size:.78rem">{{ ! empty($summary['holiday']) ? 'Holiday: ' . $summary['holiday']['title'] : 'Included in end-of-day alert' }}</div>
    </div>
  </div>

  <div class="inset-panel">
    <div class="mute" style="font-size:.8rem;margin-bottom:.4rem">Telegram Message Preview</div>
    <pre style="white-space:pre-wrap;font-family:inherit;margin:0;font-size:.86rem;line-height:1.45">{{ $previewText }}</pre>
  </div>
</div>
@endsection
