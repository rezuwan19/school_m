@extends('layout')
@section('title', 'Scan ID')
@section('content')
<div class="card scan-hero">
  <div class="auth-icon" style="margin-bottom:.85rem" aria-hidden="true">
    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M4 17v2a1 1 0 0 0 1 1h2M17 20h2a1 1 0 0 0 1-1v-2M7 12h10"/></svg>
  </div>
  <h1>Scan ID or Money Receipt</h1>
  <p class="mute" style="margin:.45rem 0 1.25rem">Scan a Student ID, Teacher ID, or Money Receipt barcode / QR code (or type the ID / Receipt No. and press Enter).</p>
  <form method="post" action="{{ route('scan.lookup') }}" id="scanForm">
    @csrf
    <input name="uid" id="uid" class="scan-input" autocomplete="off" placeholder="S0000123 / T0000018 / B000042">
    <div style="margin-top:1rem;display:flex;justify-content:center;gap:.55rem;flex-wrap:wrap">
      <button type="submit">Open Profile / Receipt</button>
      <button type="button" id="scanCameraBtn" class="sec">Camera Scan</button>
    </div>
  </form>
</div>

@include('partials.camera-scanner', [
  'panelId' => 'scanCamPanel',
  'videoId' => 'scanCamVideo',
  'statusId' => 'scanCamStatus',
  'errorId' => 'scanCamError',
  'switchBtnId' => 'scanCamSwitch',
  'stopBtnId' => 'scanCamStop',
])
@endsection
@push('scripts')
<script src="{{ asset('js/camera-scanner.js') }}"></script>
<script>
window.AmsCameraScanner?.init({
  startBtnId: 'scanCameraBtn',
  stopBtnId: 'scanCamStop',
  switchBtnId: 'scanCamSwitch',
  panelId: 'scanCamPanel',
  videoId: 'scanCamVideo',
  statusId: 'scanCamStatus',
  errorId: 'scanCamError',
  inputId: 'uid',
  formId: 'scanForm',
});
const i = document.getElementById('uid');
const isTouchDevice = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
function maybeFocusScan() {
  if (isTouchDevice) return;
  const camPanel = document.getElementById('scanCamPanel');
  if (camPanel && camPanel.style.display !== 'none') return;
  i.focus();
}
if (!isTouchDevice) i.focus();
document.addEventListener('click', (e) => {
  if (!e.target.closest('button, a, header, input, label')) maybeFocusScan();
});
window.addEventListener('focus', maybeFocusScan);
</script>
@endpush
