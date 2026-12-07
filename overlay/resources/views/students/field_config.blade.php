@extends('layout')
@section('title', 'Registration Field Configuration')
@section('content')
<a class="back-link" href="{{ route('students.index') }}">&larr; Students</a>

<div class="page-head">
  <div>
    <h1>Academic-Year Registration Field Settings</h1>
    <p class="page-head-sub">Control which registration fields are Enabled, Mandatory, and Editable separately for each Academic Year without affecting other years or existing student records.</p>
  </div>
  @if ($selectedYear)
    <div class="page-actions">
      <a class="btn sec" href="{{ route('students.create', ['year_id' => $selectedYear->id, 'preview' => 1]) }}" target="_blank">
        Preview {{ $selectedYear->name }} form &rarr;
      </a>
    </div>
  @endif
</div>

<div class="grid grid-2" style="margin-bottom:1.1rem">
  <form method="get" action="{{ route('students.field_config') }}" class="card row" style="margin-bottom:0;align-items:flex-end">
    <div style="flex:2">
      <label for="cfg-year-select">Select Academic Year to configure</label>
      <select id="cfg-year-select" name="year_id" onchange="this.form.submit()" style="width:100%">
        @foreach ($years as $y)
          <option value="{{ $y->id }}" @selected($selectedYear && $selectedYear->id === $y->id)>
            {{ $y->name }} {{ $y->is_current ? '(Current)' : '' }}
          </option>
        @endforeach
      </select>
    </div>
    <div class="fit">
      <button type="submit" class="sec">Load year</button>
    </div>
  </form>

  <form method="post" action="{{ route('students.field_config.copy') }}" class="card row" style="margin-bottom:0;align-items:flex-end">
    @csrf
    <div>
      <label for="copy-from">Copy settings from</label>
      <select id="copy-from" name="from_year_id" style="width:100%">
        @foreach ($years as $y)
          <option value="{{ $y->id }}" @selected($selectedYear && $selectedYear->id === $y->id)>{{ $y->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="copy-to">To Academic Year</label>
      <select id="copy-to" name="to_year_id" style="width:100%">
        @foreach ($years as $y)
          <option value="{{ $y->id }}" @selected($selectedYear && $selectedYear->id !== $y->id)>{{ $y->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="fit">
      <button type="submit" class="sec">Copy to year</button>
    </div>
  </form>
</div>

@if ($selectedYear)
<form method="post" action="{{ route('students.field_config.update') }}">
  @csrf
  <input type="hidden" name="academic_year_id" value="{{ $selectedYear->id }}">

  <div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
    <div>
      <span class="eyebrow">Active Scope</span>
      <h2 style="margin:.15rem 0">Configuring Academic Year: <span class="num">{{ $selectedYear->name }}</span></h2>
      <p class="mute" style="margin:0">Turning <strong>Enabled</strong> OFF hides the field on the {{ $selectedYear->name }} registration form. Turning <strong>Mandatory</strong> ON enforces frontend &amp; backend validation on final submission.</p>
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <button type="button" class="sec sm" id="enableAllBtn">Enable all</button>
      <button type="button" class="sec sm" id="optionalAllBtn">Make optional (except core)</button>
      <button type="submit">Save {{ $selectedYear->name }} configuration</button>
    </div>
  </div>

  @foreach ($grouped as $moduleName => $fields)
  <div class="card">
    <div class="card-header">
      <h2>{{ $moduleName }}</h2>
      <span class="tag num">{{ count($fields) }} fields</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Field</th>
            <th style="width:9.5rem">Enabled</th>
            <th style="width:9.5rem">Mandatory</th>
            <th style="width:9.5rem">Editable after submit</th>
          </tr>
        </thead>
        <tbody>
        @foreach ($fields as $f)
          <tr data-cfg-row>
            <td>
              <strong>{{ $f['label'] }}</strong>
              <div class="mute" style="font-size:.78rem"><code>{{ $f['key'] }}</code> @if ($f['locked_enabled'])&middot; Core system field @endif</div>
            </td>
            <td>
              @if ($f['locked_enabled'])
                <input type="hidden" name="fields[{{ $f['key'] }}][enabled]" value="1">
                <span class="tag ok">Always ON</span>
              @else
                <label class="check-label">
                  <input type="checkbox" name="fields[{{ $f['key'] }}][enabled]" value="1" @checked($f['enabled']) data-cfg-enabled>
                  <span>Enabled</span>
                </label>
              @endif
            </td>
            <td>
              @if ($f['locked_enabled'])
                <input type="hidden" name="fields[{{ $f['key'] }}][mandatory]" value="1">
                <span class="tag warn">Required</span>
              @else
                <label class="check-label">
                  <input type="checkbox" name="fields[{{ $f['key'] }}][mandatory]" value="1" @checked($f['mandatory']) data-cfg-mandatory>
                  <span>Mandatory</span>
                </label>
              @endif
            </td>
            <td>
              <label class="check-label">
                <input type="checkbox" name="fields[{{ $f['key'] }}][editable]" value="1" @checked($f['editable']) data-cfg-editable>
                <span>Editable</span>
              </label>
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </div>
  @endforeach

  <div class="card" style="display:flex;justify-content:flex-end;gap:.6rem">
    <a class="btn sec" href="{{ route('students.create', ['year_id' => $selectedYear->id, 'preview' => 1]) }}" target="_blank">Preview {{ $selectedYear->name }} form</a>
    <button type="submit">Save {{ $selectedYear->name }} configuration</button>
  </div>
</form>

<div class="card">
  <h2>Configuration History ({{ $selectedYear->name }})</h2>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th style="width:11rem">Timestamp</th><th style="width:8rem">Action</th><th>Summary</th><th style="width:11rem">Changed by</th></tr>
      </thead>
      <tbody>
      @forelse ($logs as $log)
        <tr>
          <td class="num">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
          <td><span class="tag">{{ $log->action }}</span></td>
          <td>{{ $log->summary }}</td>
          <td>{{ $log->actor?->name ?? 'System' }}</td>
        </tr>
      @empty
        <tr><td colspan="4" class="mute">No custom field changes logged for {{ $selectedYear->name }} yet (using standard defaults).</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<script>
(function () {
  const rows = Array.from(document.querySelectorAll('[data-cfg-row]'));
  function syncRow(r) {
    const en = r.querySelector('[data-cfg-enabled]');
    const ma = r.querySelector('[data-cfg-mandatory]');
    if (!en || !ma) return;
    if (!en.checked) {
      ma.checked = false;
      ma.disabled = true;
      r.style.opacity = '0.62';
    } else {
      ma.disabled = false;
      r.style.opacity = '1';
    }
  }
  rows.forEach((r) => {
    const en = r.querySelector('[data-cfg-enabled]');
    if (en) en.addEventListener('change', () => syncRow(r));
    syncRow(r);
  });
  document.getElementById('enableAllBtn')?.addEventListener('click', () => {
    rows.forEach((r) => {
      const en = r.querySelector('[data-cfg-enabled]');
      if (en) en.checked = true;
      syncRow(r);
    });
  });
  document.getElementById('optionalAllBtn')?.addEventListener('click', () => {
    rows.forEach((r) => {
      const ma = r.querySelector('[data-cfg-mandatory]');
      if (ma) ma.checked = false;
    });
  });
})();
</script>
@else
<div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
  <p class="mute" style="margin:0">Create an Academic Year in Settings first before configuring registration fields.</p>
  @can('management.settings')
    <a class="btn sm" href="{{ route('settings.edit') }}#academic-years">+ Create Academic Year &rarr;</a>
  @endcan
</div>
@endif
@endsection
