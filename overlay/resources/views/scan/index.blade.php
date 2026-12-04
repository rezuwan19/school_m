@extends('layout')
@section('title', 'Scan ID')
@section('content')
<div class="card scan-hero">
  <div class="auth-icon" style="margin-bottom:.85rem" aria-hidden="true">
    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M4 17v2a1 1 0 0 0 1 1h2M17 20h2a1 1 0 0 0 1-1v-2M7 12h10"/></svg>
  </div>
  <h1>Scan ID</h1>
  <p class="mute" style="margin:.45rem 0 1.25rem">Point the reader at the card's barcode (the reader presses Enter by itself), or type the ID and press Enter.</p>
  <form method="post" action="{{ route('scan.lookup') }}" id="scanForm">
    @csrf
    <input name="uid" id="uid" class="scan-input" autocomplete="off" autofocus placeholder="S0000123">
    <div style="margin-top:1rem">
      <button type="submit">Open profile</button>
    </div>
  </form>
</div>
@endsection
@push('scripts')
<script>
const i = document.getElementById('uid');
document.addEventListener('click', (e) => {
  if (!e.target.closest('button, a, header')) i.focus();
});
window.addEventListener('focus', () => i.focus());
</script>
@endpush
