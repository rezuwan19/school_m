<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ID Cards</title>
<style>
  :root {
    --font-sans: -apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", system-ui, "Noto Sans Bengali", sans-serif;
  }
  * { box-sizing: border-box; }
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
    padding: 12px 20px;
    background: rgba(255, 255, 255, 0.78);
    -webkit-backdrop-filter: blur(20px) saturate(180%);
    backdrop-filter: blur(20px) saturate(180%);
    border-bottom: 1px solid rgba(60, 60, 67, 0.14);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }
  .toolbar-meta {
    font-size: 0.9rem;
    font-weight: 600;
    color: #424245;
  }
  .print-btn {
    font: inherit;
    font-size: 0.88rem;
    font-weight: 600;
    border: 0;
    border-radius: 999px;
    padding: 8px 18px;
    background: #0071e3;
    color: #ffffff;
    cursor: pointer;
    transition: transform 90ms ease-out, background 140ms ease;
  }
  .print-btn:hover { background: #0077ed; }
  .print-btn:active { transform: scale(0.97); }
  .sheet {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
  }
  .card {
    width: 86mm;
    height: 54mm;
    background: #ffffff;
    border: 1px solid rgba(0, 0, 0, 0.14);
    border-radius: 3mm;
    padding: 3.5mm 4mm;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    page-break-inside: avoid;
    overflow: hidden;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.06);
  }
  .school {
    font-weight: 700;
    font-size: 10pt;
    letter-spacing: -0.01em;
    text-align: center;
    border-bottom: 1px solid rgba(0, 0, 0, 0.12);
    padding-bottom: 1.6mm;
  }
  .name {
    font-size: 12.5pt;
    font-weight: 700;
    letter-spacing: -0.015em;
    margin-top: 1.5mm;
  }
  .line {
    font-size: 9pt;
    color: #424245;
    line-height: 1.3;
  }
  .bar { text-align: center; }
  .bar svg { max-width: 100%; height: 15.5mm; }
  @media print {
    body { background: #ffffff; padding: 0; }
    .noprint { display: none !important; }
    .card {
      border: 1px solid #000000;
      box-shadow: none;
    }
  }
</style>
</head>
<body>
<div class="toolbar noprint">
  <span class="toolbar-meta">{{ $school }} &middot; {{ $cards->count() }} card(s)</span>
  <button class="print-btn" onclick="window.print()">Print cards</button>
</div>
<div class="sheet">
@forelse ($cards as $c)
  <div class="card">
    <div class="school">{{ $school }}</div>
    <div style="display:flex;align-items:center;gap:3mm">
      @if (! empty($c['photo']))
        <img src="{{ $c['photo'] }}" alt="" style="width:15mm;height:18mm;object-fit:cover;border-radius:1.6mm;border:1px solid rgba(0,0,0,0.16);flex-shrink:0">
      @endif
      <div style="min-width:0">
        <div class="name">{{ $c['name'] }}</div>
        <div class="line">{{ $c['line1'] }}</div>
        <div class="line">{{ $c['line2'] }}</div>
      </div>
    </div>
    <div class="bar"><svg class="barcode" data-uid="{{ $c['uid'] }}"></svg></div>
  </div>
@empty
  <p>No cards.</p>
@endforelse
</div>
<script src="{{ asset('js/JsBarcode.all.min.js') }}"></script>
<script>document.querySelectorAll('svg.barcode').forEach(function (e) { JsBarcode(e, e.dataset.uid, {format: 'CODE128', height: 45, displayValue: true, fontSize: 14, margin: 0}); });</script>
</body>
</html>
