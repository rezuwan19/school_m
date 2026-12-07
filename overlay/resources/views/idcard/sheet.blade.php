<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title ?? 'ID Cards' }} — {{ $school }}</title>
<style>
  :root {
    --font-sans: -apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", system-ui, "Noto Sans Bengali", sans-serif;
  }
  * { box-sizing: border-box; }
  @page {
    size: {{ $pageSize }} portrait;
    margin: 8mm;
  }
  body {
    font-family: var(--font-sans);
    margin: 0;
    padding: 0 18px 28px;
    background: #f5f5f7;
    color: #1d1d1f;
    -webkit-font-smoothing: antialiased;
  }
  .toolbar {
    position: sticky;
    top: 0;
    z-index: 10;
    margin: 0 -18px 18px;
    padding: 10px 18px;
    background: rgba(255, 255, 255, 0.88);
    -webkit-backdrop-filter: blur(20px) saturate(180%);
    backdrop-filter: blur(20px) saturate(180%);
    border-bottom: 1px solid rgba(60, 60, 67, 0.14);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
  }
  .toolbar-meta {
    font-size: 0.9rem;
    font-weight: 600;
    color: #1d1d1f;
  }
  .toolbar-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
  }
  .toolbar select {
    font: inherit;
    font-size: 0.84rem;
    padding: 6px 10px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #fff;
  }
  .print-btn {
    font: inherit;
    font-size: 0.86rem;
    font-weight: 600;
    border: 0;
    border-radius: 999px;
    padding: 8px 18px;
    background: #0071e3;
    color: #ffffff;
    cursor: pointer;
  }
  .print-btn:hover { background: #0077ed; }
  .page {
    display: grid;
    grid-template-columns: repeat({{ $cols }}, {{ $cols === 3 ? '61mm' : '86mm' }});
    gap: {{ $cols === 3 ? '4mm' : '6mm' }};
    justify-content: center;
    margin: 0 auto 14mm;
    background: #ffffff;
    padding: 6mm;
    border-radius: 8px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    width: fit-content;
    page-break-after: always;
    break-after: page;
  }
  .page:last-child {
    page-break-after: auto;
    break-after: auto;
    margin-bottom: 0;
  }
  .card {
    width: {{ $cols === 3 ? '61mm' : '86mm' }};
    height: {{ $cols === 3 ? '42mm' : '54mm' }};
    background: #ffffff;
    border: 1px solid rgba(0, 0, 0, 0.18);
    border-radius: 3mm;
    padding: {{ $cols === 3 ? '2.5mm 3mm' : '3.5mm 4mm' }};
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    page-break-inside: avoid;
    break-inside: avoid;
    overflow: hidden;
  }
  .school {
    font-weight: 700;
    font-size: {{ $cols === 3 ? '8pt' : '10pt' }};
    letter-spacing: -0.01em;
    text-align: center;
    border-bottom: 1px solid rgba(0, 0, 0, 0.12);
    padding-bottom: 1.2mm;
  }
  .name {
    font-size: {{ $cols === 3 ? '9.5pt' : '12pt' }};
    font-weight: 700;
    letter-spacing: -0.015em;
    margin-top: 1mm;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .line {
    font-size: {{ $cols === 3 ? '7.2pt' : '8.8pt' }};
    color: #424245;
    line-height: 1.28;
  }
  .bar { text-align: center; }
  .bar svg { max-width: 100%; height: {{ $cols === 3 ? '11.5mm' : '15mm' }}; }
  @media print {
    body { background: #ffffff; padding: 0; }
    .noprint { display: none !important; }
    .page {
      box-shadow: none;
      border-radius: 0;
      padding: 0;
      margin: 0 auto;
    }
    .card {
      border: 1px solid #000000;
    }
  }
</style>
</head>
<body>
<div class="toolbar noprint">
  <span class="toolbar-meta">{{ $title ?? 'ID Cards' }} &middot; {{ $cards->count() }} card(s) ({{ $cards->chunk($perPage)->count() }} {{ $pageSize }} page(s))</span>
  <form method="get" class="toolbar-controls">
    @foreach (request()->except(['page_size', 'per_page']) as $qk => $qv)
      @if (is_scalar($qv))
        <input type="hidden" name="{{ $qk }}" value="{{ $qv }}">
      @endif
    @endforeach
    <label style="font-size:.82rem;color:#475569">Page Size:
      <select name="page_size" onchange="this.form.submit()">
        @foreach ($pageSizes as $szKey => $szLabel)
          <option value="{{ $szKey }}" @selected($pageSize === $szKey)>{{ $szLabel }}</option>
        @endforeach
      </select>
    </label>
    <label style="font-size:.82rem;color:#475569">Layout:
      <select name="per_page" onchange="this.form.submit()">
        @foreach ($perPageOptions as $ppKey => $ppLabel)
          <option value="{{ $ppKey }}" @selected($perPage === $ppKey)>{{ $ppLabel }}</option>
        @endforeach
      </select>
    </label>
    <button type="button" class="print-btn" onclick="window.print()">Print / Save PDF</button>
  </form>
</div>

@forelse ($cards->chunk($perPage) as $pageCards)
  <div class="page">
    @foreach ($pageCards as $c)
      <div class="card">
        <div class="school">{{ $school }}</div>
        <div style="display:flex;align-items:center;gap:2.5mm">
          @if (! empty($c['photo']))
            <img src="{{ $c['photo'] }}" alt="" style="width:{{ $cols === 3 ? '12mm' : '15mm' }};height:{{ $cols === 3 ? '14.5mm' : '18mm' }};object-fit:cover;border-radius:1.6mm;border:1px solid rgba(0,0,0,0.16);flex-shrink:0">
          @endif
          <div style="min-width:0;flex:1">
            <div class="name">{{ $c['name'] }}</div>
            <div class="line">{{ $c['line1'] }}</div>
            <div class="line">{{ $c['line2'] }}</div>
          </div>
        </div>
        <div class="bar"><svg class="barcode" data-uid="{{ $c['uid'] }}"></svg></div>
      </div>
    @endforeach
  </div>
@empty
  <p style="text-align:center;margin-top:2rem">No active ID cards found for this filter.</p>
@endforelse

<script src="{{ asset('js/JsBarcode.all.min.js') }}"></script>
<script>document.querySelectorAll('svg.barcode').forEach(function (e) { JsBarcode(e, e.dataset.uid, {format: 'CODE128', height: 42, displayValue: true, fontSize: 13, margin: 0}); });</script>
</body>
</html>
