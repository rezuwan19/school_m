@extends('layout')
@section('title', 'Attendance scan')
@section('content')
<div class="page-head">
  <div>
    <h1>Attendance scan</h1>
    <p class="page-head-sub">Gate &amp; classroom barcode scanner ({{ $todayDate }}) &middot; <strong>{{ $scopeNote ?? '' }}</strong></p>
  </div>
  <div class="page-actions">
    @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
      <a class="btn sec" href="{{ route('attendance.visual') }}">Visual attendance</a>
    @endif
    <span class="tag ok num">Checked in: {{ $count }}</span>
    <span class="tag num">Checked out: {{ $summary['checked_out'] }}</span>
  </div>
</div>

@if ($holiday)
<div class="ok" style="background:var(--warn-soft);border-color:rgba(178,80,0,0.28);color:var(--warn)">
  <span><strong>Today is a Holiday ({{ $holiday['title'] }})</strong> — Attendance is optional today.</span>
  <span class="tag warn">Holiday</span>
</div>
@endif

@php($scan = session('scan'))
@if ($scan)
<div class="card scan-banner {{ $scan['level'] === 'success' ? '' : ($scan['level'] === 'warning' ? 'is-warning' : 'is-bad') }}" id="scanResultBanner" data-scan-ok="{{ $scan['ok'] ? '1' : '0' }}">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
    <div style="display:flex;align-items:center;gap:.85rem">
      @if (! empty($scan['photo_url']))
        <img src="{{ $scan['photo_url'] }}" alt="{{ $scan['name'] ?? '' }}" style="width:56px;height:56px;border-radius:12px;object-fit:cover;border:1px solid var(--border)">
      @elseif (! empty($scan['name']))
        <span class="user-avatar" style="width:52px;height:52px;border-radius:12px;font-size:1.25rem">{{ mb_strtoupper(mb_substr($scan['name'], 0, 1)) }}</span>
      @endif
      <div>
        <div style="font-size:1.35rem;font-weight:700;letter-spacing:-0.02em">{{ $scan['name'] ?? '' }}</div>
        <div class="mute num">{{ $scan['uid'] }}{{ $scan['detail'] ? ' · ' . $scan['detail'] : '' }}</div>
      </div>
    </div>
    <span class="tag {{ $scan['level'] === 'success' ? 'ok' : ($scan['level'] === 'warning' ? 'warn' : 'bad') }}">{{ $scan['message'] }}</span>
  </div>
</div>
@endif

<form method="post" action="{{ route('attendance.scan') }}" class="card row" id="kioskScanForm">@csrf
  <div style="flex:4">
    <label for="uid">Barcode / Permanent ID (auto-submits on barcode scan or Enter)</label>
    <input name="uid" id="uid" class="scan-input" autocomplete="off" placeholder="Scan Student (S...) or Teacher (T...) card">
  </div>
  <div class="fit" style="display:flex;gap:.45rem;flex-wrap:wrap">
    <button type="submit" style="padding:.92rem 1.4rem">Scan</button>
    <button type="button" id="kioskCameraBtn" class="sec" style="padding:.92rem 1.1rem">Camera Scan</button>
  </div>
</form>

@include('partials.camera-scanner', [
  'panelId' => 'kioskCamPanel',
  'videoId' => 'kioskCamVideo',
  'statusId' => 'kioskCamStatus',
  'errorId' => 'kioskCamError',
  'switchBtnId' => 'kioskCamSwitch',
  'stopBtnId' => 'kioskCamStop',
  'autoReopenId' => 'kioskCamReopen',
  'showAutoReopen' => true,
])

{{-- Today's Live Date Summary on Gate Scanner --}}
<div class="grid">
  <div class="card stat-card">
    <div class="stat-label">Students today</div>
    <div class="stat" style="color:var(--ok)">{{ $summary['students_present'] }} <span class="mute" style="font-size:1rem;font-weight:500">/ {{ $summary['students_total'] }}</span></div>
    <div class="mute num">{{ $holiday ? 'Holiday' : 'Absent: ' . $summary['students_absent'] }}</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Teachers today</div>
    <div class="stat" style="color:var(--ok)">{{ $summary['teachers_present'] }} <span class="mute" style="font-size:1rem;font-weight:500">/ {{ $summary['teachers_total'] }}</span></div>
    <div class="mute num">{{ $holiday ? 'Holiday' : 'Absent: ' . $summary['teachers_absent'] }}</div>
  </div>
</div>

<div class="card">
  <h2>Recent scans ({{ $todayDate }})</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Type</th><th>Person</th><th>Class / Year</th><th>Status</th><th>In</th><th>Out</th></tr></thead>
      <tbody>
      @forelse ($recent as $r)
        <tr>
          <td><span class="uid">{{ $r['uid'] }}</span></td>
          <td><span class="tag">{{ ucfirst($r['type']) }}</span></td>
          <td>
            <div style="display:flex;align-items:center;gap:.5rem">
              @if (! empty($r['photo_url']))
                <img src="{{ $r['photo_url'] }}" alt="" style="width:28px;height:28px;border-radius:50%;object-fit:cover;border:1px solid var(--border)">
              @else
                <span class="user-avatar" style="width:28px;height:28px;font-size:.74rem">{{ mb_strtoupper(mb_substr($r['name'], 0, 1)) }}</span>
              @endif
              <strong>{{ $r['name'] }}</strong>
            </div>
          </td>
          <td class="num">{{ $r['detail'] ?? '-' }}</td>
          <td><span class="tag {{ $r['status'] === 'late' ? 'warn' : 'ok' }}">{{ $r['status'] }}</span></td>
          <td class="num">{{ $r['in'] }}</td>
          <td class="num">{{ $r['out'] ?? '-' }}</td>
        </tr>
      @empty
        <tr><td colspan="7" class="mute">Nobody has scanned yet today.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/camera-scanner.js') }}"></script>
<script>
window.AmsCameraScanner?.init({
  startBtnId: 'kioskCameraBtn',
  stopBtnId: 'kioskCamStop',
  switchBtnId: 'kioskCamSwitch',
  panelId: 'kioskCamPanel',
  videoId: 'kioskCamVideo',
  statusId: 'kioskCamStatus',
  errorId: 'kioskCamError',
  autoReopenId: 'kioskCamReopen',
  inputId: 'uid',
  formId: 'kioskScanForm',
});
const scanInput = document.getElementById('uid');
const scanForm = document.getElementById('kioskScanForm');
let scanTimer = null;
let submitted = false;

function submitScan() {
  if (submitted) return;
  if (!scanInput.value.trim()) return;
  submitted = true;
  scanForm.submit();
}

scanInput.addEventListener('input', () => {
  clearTimeout(scanTimer);
  const val = scanInput.value.trim();
  // Auto-submit as soon as a complete 8-char barcode ID (S0000123 / T0000042) is scanned
  if (/^[ST]\d{7}$/i.test(val)) {
    scanTimer = setTimeout(submitScan, 110);
  }
});

scanForm.addEventListener('submit', () => {
  submitted = true;
});

const isTouchDevice = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
function maybeFocusInput() {
  if (isTouchDevice) return;
  const camPanel = document.getElementById('kioskCamPanel');
  if (camPanel && camPanel.style.display !== 'none') return;
  scanInput.focus();
}

if (!isTouchDevice && !sessionStorage.getItem('ams_cam_reopen_kioskScanForm')) {
  scanInput.focus();
}
document.addEventListener('click', (e) => {
  if (!e.target.closest('button, a, header, input, label')) maybeFocusInput();
});
window.addEventListener('focus', maybeFocusInput);

// Subtle multimodal confirmation tone on completed scan
const banner = document.getElementById('scanResultBanner');
if (banner && (window.AudioContext || window.webkitAudioContext)) {
  try {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    const ctx = new Ctx();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    const isOk = banner.dataset.scanOk === '1';
    osc.type = 'sine';
    osc.frequency.setValueAtTime(isOk ? 880 : 280, ctx.currentTime);
    if (isOk) osc.frequency.exponentialRampToValueAtTime(1174, ctx.currentTime + 0.08);
    gain.gain.setValueAtTime(0.06, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.16);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.17);
  } catch (_) {}
}
</script>
@endpush
