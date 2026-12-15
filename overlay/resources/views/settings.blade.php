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

<div class="card" id="academic-years">
  <div class="card-header">
    <div>
      <span class="eyebrow">Academic Calendar</span>
      <h2>Academic Years</h2>
      <p class="mute" style="margin-top:.15rem">Required for Exams, Results, Admissions, Fee Structures, and Routines.</p>
    </div>
    <span class="tag num">{{ $academicYears->count() }} year(s)</span>
  </div>

  @if ($academicYears->isNotEmpty())
    <div style="display:flex;flex-wrap:wrap;gap:.55rem;margin-bottom:1rem">
      @foreach ($academicYears as $ay)
        <div class="inset-panel" style="display:flex;align-items:center;gap:.6rem;padding:.45rem .75rem">
          <strong>{{ $ay->name }}</strong>
          <span class="mute num" style="font-size:.78rem">{{ $ay->starts_on?->toDateString() }} &rarr; {{ $ay->ends_on?->toDateString() }}</span>
          @if ($ay->is_current)
            <span class="tag ok">Current</span>
          @else
            <form method="post" action="{{ route('settings.years.current', $ay->id) }}" class="inline">
              @csrf
              <button type="submit" class="sec sm">Set Current</button>
            </form>
          @endif
        </div>
      @endforeach
    </div>
  @endif

  <form method="post" action="{{ route('settings.years.store') }}" class="row">
    @csrf
    <div>
      <label for="ay_name">Year Name *</label>
      <input id="ay_name" name="name" value="{{ old('name', date('Y')) }}" placeholder="e.g. {{ date('Y') }}" required style="width:100%">
    </div>
    <div>
      <label for="ay_start">Starts On *</label>
      <input id="ay_start" type="date" name="starts_on" value="{{ old('starts_on', date('Y') . '-01-01') }}" required style="width:100%">
    </div>
    <div>
      <label for="ay_end">Ends On *</label>
      <input id="ay_end" type="date" name="ends_on" value="{{ old('ends_on', date('Y') . '-12-31') }}" required style="width:100%">
    </div>
    <div style="display:flex;align-items:center;padding-top:1.3rem">
      <label class="check-label">
        <input type="checkbox" name="is_current" value="1" checked>
        <span>Set as current year</span>
      </label>
    </div>
    <div class="fit"><button type="submit">+ Create Academic Year</button></div>
  </form>
</div>

<form method="post" action="{{ route('settings.update') }}" class="card">
  @csrf
  @foreach ($fields as $key => [$label, $default, $help])
    @if (str_starts_with($key, 'receipt.'))
      @continue
    @endif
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
      @elseif (in_array($key, ['attendance.start_time', 'attendance.teacher_start_time', 'attendance.end_time', 'attendance.half_day_end_time', 'attendance.checkout_after', 'attendance.absent_cutoff_time'], true))
        <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap" @if ($key === 'attendance.absent_cutoff_time') id="biometric-settings" @endif>
          <input id="setting_{{ $inputName }}" type="time" name="{{ $inputName }}" value="{{ $values[$key] }}" style="max-width:220px">
          <span class="tag num">Active: {{ \App\Support\SchoolTime::fmt($values[$key]) }}</span>
        </div>
      @elseif ($key === 'attendance.half_day_weekday')
        <select id="setting_{{ $inputName }}" name="{{ $inputName }}" style="width:100%;max-width:340px">
          <option value="" @selected(($values[$key] ?? '') === '')>None / অর্ধদিবস নেই</option>
          <option value="sat" @selected(($values[$key] ?? 'sat') === 'sat')>Saturday / শনিবার</option>
          <option value="sun" @selected(($values[$key] ?? '') === 'sun')>Sunday / রবিবার</option>
          <option value="mon" @selected(($values[$key] ?? '') === 'mon')>Monday / সোমবার</option>
          <option value="tue" @selected(($values[$key] ?? '') === 'tue')>Tuesday / মঙ্গলবার</option>
          <option value="wed" @selected(($values[$key] ?? '') === 'wed')>Wednesday / বুধবার</option>
          <option value="thu" @selected(($values[$key] ?? '') === 'thu')>Thursday / বৃহস্পতিবার</option>
          <option value="fri" @selected(($values[$key] ?? '') === 'fri')>Friday / শুক্রবার</option>
        </select>
      @elseif ($key === 'attendance.calculation_method')
        <select id="setting_{{ $inputName }}" name="{{ $inputName }}" style="width:100%">
          <option value="punch_state_first_in_last_out" @selected($values[$key] === 'punch_state_first_in_last_out')>Punch State + First-In / Last-Out (Recommended)</option>
          <option value="first_in_last_out" @selected($values[$key] === 'first_in_last_out')>First-In / Last-Out (Ignore Punch States)</option>
        </select>
      @else
        <input id="setting_{{ $inputName }}" name="{{ $inputName }}" value="{{ $values[$key] }}" style="width:100%">
      @endif
    </div>
  @endforeach

  {{-- MONEY RECEIPT DOMAIN, QR CODE & VISIBLE FIELDS --}}
  <div class="inset-panel" id="receipt-settings" style="margin-top:1.1rem">
    <span class="eyebrow">80mm POS &amp; PDF Money Receipt</span>
    <h2 style="margin:.2rem 0 .25rem">Money Receipt Verification Domain, QR &amp; Visible Fields</h2>
    <p class="mute" style="margin-bottom:.85rem">Set the domain hosted for your school and choose exactly which fields appear on printed &amp; PDF guardian receipts.</p>

    <div class="row">
      <div style="flex:1.5">
        <label for="setting_receipt_domain">Verification Domain (before <code>/verify/receipt/...</code>)</label>
        <input id="setting_receipt_domain" name="receipt_domain" value="{{ $values['receipt.domain'] ?? '' }}" placeholder="e.g. https://amtoli-school.com (blank = current host)" style="width:100%">
        <div class="mute" style="font-size:.76rem;margin-top:.25rem">
          QR Link Preview: <code id="receiptDomainPreview">{{ $receiptDomainPreview ?? '' }}</code>
        </div>
      </div>
      <div>
        <label for="setting_receipt_qr_direct_pdf">When QR Code Is Scanned</label>
        <select id="setting_receipt_qr_direct_pdf" name="receipt_qr_direct_pdf" style="width:100%">
          <option value="0" @selected(($values['receipt.qr_direct_pdf'] ?? '0') === '0')>Open Verification Page (with Download PDF button)</option>
          <option value="1" @selected(($values['receipt.qr_direct_pdf'] ?? '0') === '1')>Open / Download Official PDF Directly</option>
        </select>
      </div>
    </div>

    <div style="margin-top:.75rem">
      <label for="setting_receipt_footer_note">Receipt Footer Note</label>
      <input id="setting_receipt_footer_note" name="receipt_footer_note" value="{{ $values['receipt.footer_note'] ?? 'Computer generated official receipt — Thank you!' }}" style="width:100%">
    </div>

    <div style="margin-top:.95rem">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.6rem">
        <div style="font-weight:600;font-size:.88rem">Select A-to-Z Fields to Show on Money Receipt (POS, Verify Page &amp; PDF):</div>
        <div style="display:flex;gap:.35rem">
          <button type="button" class="sec sm" onclick="document.querySelectorAll('#receipt-settings input[type=checkbox]').forEach(c => c.checked = true)">Select All</button>
          <button type="button" class="sec sm" onclick="document.querySelectorAll('#receipt-settings input[type=checkbox]').forEach(c => c.checked = c.dataset.default === '1')">Reset Defaults</button>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:.75rem">
        @foreach (($receiptGroupedFields ?? []) as $groupName => $groupFields)
          <div style="background:rgba(255,255,255,.55);border:1px solid rgba(0,0,0,.08);border-radius:10px;padding:.65rem .75rem">
            <div style="font-weight:700;font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.45rem;opacity:.75">{{ $groupName }}</div>
            <div style="display:flex;flex-direction:column;gap:.35rem">
              @foreach ($groupFields as $rKey => $rMeta)
                @php($rInput = str_replace('.', '_', $rKey))
                <label class="check-label" style="font-size:.84rem">
                  <input type="hidden" name="{{ $rInput }}" value="0">
                  <input type="checkbox" name="{{ $rInput }}" value="1" data-default="{{ $rMeta['default'] }}" @checked(($values[$rKey] ?? $rMeta['default']) === '1')>
                  <span>{{ $rMeta['label'] }}</span>
                </label>
              @endforeach
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </div>

  <div class="divider"></div>
  <button>Save</button>
</form>

<script>
(function () {
  const domInp = document.getElementById('setting_receipt_domain');
  const modeSel = document.getElementById('setting_receipt_qr_direct_pdf');
  const prev = document.getElementById('receiptDomainPreview');
  if (!domInp || !modeSel || !prev) return;
  function updatePrev() {
    let base = (domInp.value || '').trim();
    if (!base) {
      base = window.location.origin;
    } else if (!/^https?:\/\//i.test(base)) {
      base = 'https://' + base.replace(/^\/+/, '');
    }
    base = base.replace(/\/+$/, '');
    const suffix = modeSel.value === '1' ? '/verify/receipt/B000042/pdf?sig=...' : '/verify/receipt/B000042?sig=...';
    prev.textContent = base + suffix;
  }
  domInp.addEventListener('input', updatePrev);
  modeSel.addEventListener('change', updatePrev);
})();
</script>
@endsection
