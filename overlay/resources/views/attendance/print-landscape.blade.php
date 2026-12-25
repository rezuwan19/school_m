@php
  $type = (string) ($report['type'] ?? 'teacher');
  $period = (string) ($report['period'] ?? 'monthly');
  $school = $report['school'] ?? [];
  $schoolName = (string) ($school['name'] ?? 'ANT Bogura Model School');
  $schoolAddress = trim((string) ($school['address'] ?? ''));
  $schoolPhone = trim((string) ($school['phone'] ?? ''));
  $title = (string) ($report['title'] ?? 'Attendance Register');
  $subtitle = (string) ($report['subtitle'] ?? '');
  $generatedAt = (string) ($report['generated_at'] ?? '');
  $generatedBy = (string) ($report['generated_by'] ?? 'Staff');
  $params = $report['params'] ?? [];
  $kpis = $report['kpis'] ?? [];
  $groups = $report['groups'] ?? [];

  $showTimes = array_key_exists('show_times', $params) ? (bool) $params['show_times'] : true;
  $monthLayout = (string) ($params['month_layout'] ?? 'full');
  if (! in_array($monthLayout, ['full', 'split'], true)) {
      $monthLayout = 'full';
  }
  $autoPrint = ! empty($params['auto_print']);
  $isTeacher = $type === 'teacher';

  $baseParams = array_filter([
      'type' => $type,
      'period' => $period,
      'date' => $params['date'] ?? null,
      'week_start' => $params['week_start'] ?? null,
      'month' => $params['month'] ?? null,
      'year' => $params['year'] ?? null,
      'show_times' => $showTimes ? 1 : 0,
      'month_layout' => $period === 'monthly' ? $monthLayout : null,
      'section_id' => $params['section_id'] ?? null,
      'teacher_uid' => $params['teacher_uid'] ?? null,
  ], static fn ($v) => $v !== null && $v !== '');

  $toggleTimesUrl = route('attendance.print.sheet', array_merge($baseParams, ['show_times' => $showTimes ? 0 : 1]));
  $fullMonthUrl = route('attendance.print.sheet', array_merge($baseParams, ['month_layout' => 'full']));
  $splitMonthUrl = route('attendance.print.sheet', array_merge($baseParams, ['month_layout' => 'split']));
  $downloadPdfUrl = route('attendance.print.pdf', array_merge($baseParams, ['download' => 1]));

  $kpiToneClass = static function (?string $tone): string {
      $t = strtolower(trim((string) $tone));
      return match ($t) {
          'ok', 'p', 'present', 'green', 'success' => 'kpi-p',
          'warn', 'l', 'late', 'amber', 'warning' => 'kpi-l',
          'bad', 'a', 'absent', 'red', 'danger' => 'kpi-a',
          'info', 'lv', 'leave', 'blue' => 'kpi-lv',
          'rate', 'sky', 'cyan', 'primary' => 'kpi-rate',
          default => '',
      };
  };

  $statusBadgeClass = static function (?string $code): string {
      $c = strtoupper(trim((string) $code));
      return match ($c) {
          'P' => 'st-P',
          'L' => 'st-L',
          'A' => 'st-A',
          'LV' => 'st-LV',
          'H' => 'st-H',
          'INC', 'IC' => 'st-INC',
          'HD', 'HALF' => 'st-HD',
          default => 'st-NONE',
      };
  };

  $rateClass = static function ($rate): string {
      $val = is_numeric($rate) ? (float) $rate : (float) preg_replace('/[^0-9.]/', '', (string) $rate);
      if ($val >= 90.0) {
          return 'rate-high';
      }
      if ($val >= 78.0) {
          return 'rate-mid';
      }
      return 'rate-low';
  };

  $barColor = static function ($rate): string {
      $val = is_numeric($rate) ? (float) $rate : (float) preg_replace('/[^0-9.]/', '', (string) $rate);
      if ($val >= 90.0) {
          return '#15803d';
      }
      if ($val >= 78.0) {
          return '#d97706';
      }
      return '#dc2626';
  };

  $formatRate = static function ($rate, int $decimals = 1): string {
      if ($rate === null || $rate === '') {
          return '0%';
      }
      if (is_string($rate) && str_contains($rate, '%')) {
          return $rate;
      }
      return number_format((float) $rate, $decimals, '.', '') . '%';
  };

  $cleanTime = static function ($val): string {
      $s = trim((string) $val);
      return in_array($s, ['', '-', '—'], true) ? '' : $s;
  };

  $contactParts = array_filter([
      $schoolAddress,
      $schoolPhone !== '' ? 'Phone: ' . $schoolPhone : '',
  ]);
  $contactLine = implode('  |  ', $contactParts);
  $totalGroups = max(1, count($groups));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{{ $title }} — {{ $schoolName }}</title>
  <style>
    /* =========================================================================
       A4 LANDSCAPE PRINT & PREVIEW DESIGN SYSTEM
       Physical sheet: 297mm x 210mm | Margins: 7mm | Printable area: 283mm x 196mm
       ========================================================================= */
    @page {
      size: A4 landscape;
      margin: 7mm;
    }

    :root {
      --navy: #0f2942;
      --navy-mid: #1e3a5f;
      --navy-soft: #eef3f8;
      --slate-900: #0f172a;
      --slate-700: #334155;
      --slate-600: #475569;
      --slate-500: #64748b;
      --slate-300: #cbd5e1;
      --slate-200: #e2e8f0;
      --slate-100: #f1f5f9;
      --slate-50: #f8fafc;

      --p-fg: #15803d;
      --p-bg: #dcfce7;
      --l-fg: #b45309;
      --l-bg: #fef3c7;
      --a-fg: #b91c1c;
      --a-bg: #fee2e2;
      --lv-fg: #1d4ed8;
      --lv-bg: #dbeafe;
      --h-fg: #475569;
      --h-bg: #e2e8f0;
      --inc-fg: #7e22ce;
      --inc-bg: #f3e8ff;
      --hd-fg: #0369a1;
      --hd-bg: #e0f2fe;

      --sheet-w: 297mm;
      --sheet-h: 210mm;
      --margin: 7mm;
    }

    * {
      box-sizing: border-box;
    }

    html, body {
      margin: 0;
      padding: 0;
      font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, 'Helvetica Neue', Arial, sans-serif;
      color: var(--slate-900);
      background: #dbe3ec;
      -webkit-font-smoothing: antialiased;
    }

    /* -------------------------------------------------------------------------
       SCREEN-ONLY TOP TOOLBAR
       ------------------------------------------------------------------------- */
    .toolbar {
      position: sticky;
      top: 0;
      z-index: 50;
      background: linear-gradient(180deg, #0b1f33 0%, #102a43 100%);
      color: #f8fafc;
      border-bottom: 1px solid rgba(255, 255, 255, 0.12);
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.25);
      padding: 10px 18px;
    }

    .toolbar-inner {
      max-width: 1240px;
      margin: 0 auto;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 10px 14px;
    }

    .toolbar-left {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
    }

    .back-btn {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      background: rgba(255, 255, 255, 0.1);
      color: #f1f5f9;
      border: 1px solid rgba(255, 255, 255, 0.2);
      border-radius: 7px;
      padding: 6px 11px;
      font-size: 12px;
      font-weight: 600;
      text-decoration: none;
      white-space: nowrap;
      transition: background 0.15s ease;
    }

    .back-btn:hover {
      background: rgba(255, 255, 255, 0.18);
    }

    .toolbar-badge {
      background: rgba(56, 189, 248, 0.16);
      color: #7dd3fc;
      border: 1px solid rgba(125, 211, 252, 0.35);
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.04em;
      padding: 3px 8px;
      border-radius: 999px;
      text-transform: uppercase;
      white-space: nowrap;
    }

    .toolbar-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 9px;
    }

    .seg-group {
      display: inline-flex;
      align-items: center;
      background: rgba(15, 23, 42, 0.55);
      border: 1px solid rgba(148, 163, 184, 0.25);
      border-radius: 8px;
      padding: 3px;
      gap: 2px;
    }

    .seg-link {
      display: inline-block;
      color: #cbd5e1;
      text-decoration: none;
      font-size: 12px;
      font-weight: 600;
      padding: 5px 10px;
      border-radius: 6px;
      white-space: nowrap;
      transition: background 0.15s ease, color 0.15s ease;
    }

    .seg-link:hover {
      color: #ffffff;
      background: rgba(255, 255, 255, 0.08);
    }

    .seg-link.active {
      background: #2563eb;
      color: #ffffff;
      box-shadow: 0 1px 4px rgba(37, 99, 235, 0.45);
    }

    .toggle-pill {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      background: rgba(15, 23, 42, 0.55);
      border: 1px solid rgba(148, 163, 184, 0.25);
      border-radius: 8px;
      padding: 6px 11px;
      font-size: 12px;
      font-weight: 500;
      color: #e2e8f0;
      cursor: pointer;
      user-select: none;
      white-space: nowrap;
    }

    .toggle-pill input[type="checkbox"] {
      width: 14px;
      height: 14px;
      accent-color: #38bdf8;
      cursor: pointer;
      margin: 0;
    }

    .print-btn {
      appearance: none;
      border: 1px solid #34d399;
      background: linear-gradient(180deg, #10b981 0%, #059669 100%);
      color: #ffffff;
      font-family: inherit;
      font-size: 12.5px;
      font-weight: 700;
      padding: 7px 14px;
      border-radius: 8px;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      box-shadow: 0 2px 8px rgba(5, 150, 105, 0.35);
      white-space: nowrap;
    }

    .print-btn:hover {
      filter: brightness(1.06);
    }

    .dl-btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(255, 255, 255, 0.12);
      color: #f8fafc;
      border: 1px solid rgba(255, 255, 255, 0.26);
      border-radius: 8px;
      padding: 6.5px 12px;
      font-size: 12px;
      font-weight: 600;
      text-decoration: none;
      white-space: nowrap;
    }

    .dl-btn:hover {
      background: rgba(255, 255, 255, 0.2);
    }

    /* -------------------------------------------------------------------------
       SCREEN STAGE & TRUE A4 LANDSCAPE SHEET (297mm x 210mm)
       ------------------------------------------------------------------------- */
    .stage {
      padding: 18px 16px 32px;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 18px;
      overflow-x: auto;
    }

    .sheet-caption {
      width: var(--sheet-w);
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 11.5px;
      color: var(--slate-600);
      margin-bottom: -10px;
      padding: 0 2px;
    }

    .sheet-caption strong {
      color: var(--navy);
    }

    .sheet {
      width: var(--sheet-w);
      min-height: var(--sheet-h);
      padding: var(--margin);
      background: #ffffff;
      border-radius: 3px;
      border: 1px solid #cbd5e1;
      box-shadow:
        0 14px 34px rgba(15, 23, 42, 0.16),
        0 2px 6px rgba(15, 23, 42, 0.08);
      display: flex;
      flex-direction: column;
    }

    .sheet-body {
      width: 100%;
      flex: 1 1 auto;
      display: flex;
      flex-direction: column;
    }

    /* -------------------------------------------------------------------------
       OFFICIAL SCHOOL HEADER
       ------------------------------------------------------------------------- */
    .doc-header {
      display: grid;
      grid-template-columns: 44px 1fr auto;
      align-items: center;
      gap: 10px;
      padding-bottom: 6px;
      border-bottom: 1.8px solid var(--navy);
      margin-bottom: 6px;
    }

    .school-crest {
      width: 42px;
      height: 42px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .school-center {
      text-align: left;
    }

    .school-name {
      font-size: 14.5pt;
      font-weight: 800;
      letter-spacing: 0.03em;
      color: var(--navy);
      line-height: 1.1;
      text-transform: uppercase;
    }

    .school-contact {
      font-size: 7.3pt;
      color: var(--slate-600);
      margin-top: 2px;
    }

    .report-title-row {
      display: flex;
      align-items: baseline;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: 3px;
    }

    .report-title {
      font-size: 9.4pt;
      font-weight: 800;
      color: #ffffff;
      background: var(--navy);
      padding: 1.5px 8px;
      border-radius: 3px;
      letter-spacing: 0.03em;
      text-transform: uppercase;
    }

    .report-subtitle {
      font-size: 7.7pt;
      font-weight: 600;
      color: var(--slate-700);
    }

    .doc-meta {
      text-align: right;
      font-size: 7pt;
      line-height: 1.45;
      color: var(--slate-600);
      border-left: 1px solid var(--slate-200);
      padding-left: 10px;
      white-space: nowrap;
    }

    .doc-meta strong {
      color: var(--slate-900);
      font-weight: 700;
    }

    .group-banner {
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      background: var(--navy-soft);
      border: 1px solid #cbd5e1;
      border-left: 3px solid var(--navy);
      border-radius: 3px;
      padding: 3.5px 8px;
      margin-bottom: 5px;
    }

    .group-banner-title {
      font-size: 8.5pt;
      font-weight: 800;
      color: var(--navy);
    }

    .group-banner-sub {
      font-size: 7.1pt;
      font-weight: 600;
      color: var(--slate-600);
    }

    /* -------------------------------------------------------------------------
       KPI SUMMARY STRIP & LEGEND
       ------------------------------------------------------------------------- */
    .kpi-strip {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
      gap: 6px;
      margin-bottom: 5px;
    }

    .kpi-card {
      background: var(--slate-50);
      border: 1px solid var(--slate-200);
      border-left: 3px solid var(--navy);
      border-radius: 3px;
      padding: 4px 8px;
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 6px;
    }

    .kpi-card.kpi-p    { border-left-color: var(--p-fg);  background: #f6fef9; }
    .kpi-card.kpi-l    { border-left-color: var(--l-fg);  background: #fffdf5; }
    .kpi-card.kpi-a    { border-left-color: var(--a-fg);  background: #fff7f7; }
    .kpi-card.kpi-lv   { border-left-color: var(--lv-fg); background: #f5f9ff; }
    .kpi-card.kpi-rate { border-left-color: #0284c7;      background: #f0f9ff; }

    .kpi-label {
      font-size: 6.7pt;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      color: var(--slate-600);
    }

    .kpi-value {
      font-size: 10.2pt;
      font-weight: 800;
      font-variant-numeric: tabular-nums;
      color: var(--slate-900);
    }

    .kpi-card.kpi-p .kpi-value    { color: var(--p-fg); }
    .kpi-card.kpi-l .kpi-value    { color: var(--l-fg); }
    .kpi-card.kpi-a .kpi-value    { color: var(--a-fg); }
    .kpi-card.kpi-lv .kpi-value   { color: var(--lv-fg); }
    .kpi-card.kpi-rate .kpi-value { color: #0369a1; }

    .legend-bar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 6px 12px;
      background: var(--slate-50);
      border: 1px solid var(--slate-200);
      border-radius: 3px;
      padding: 3px 8px;
      margin-bottom: 6px;
      font-size: 6.8pt;
      color: var(--slate-700);
    }

    .legend-items {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
    }

    .legend-chip {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      font-weight: 600;
    }

    .code-dot {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 17px;
      height: 13px;
      padding: 0 3px;
      border-radius: 2px;
      font-size: 6.1pt;
      font-weight: 800;
      letter-spacing: 0.02em;
    }

    .st-P    { background: var(--p-bg);   color: var(--p-fg); }
    .st-L    { background: var(--l-bg);   color: var(--l-fg); }
    .st-A    { background: var(--a-bg);   color: var(--a-fg); }
    .st-LV   { background: var(--lv-bg);  color: var(--lv-fg); }
    .st-H    { background: var(--h-bg);   color: var(--h-fg); }
    .st-INC  { background: var(--inc-bg); color: var(--inc-fg); }
    .st-HD   { background: var(--hd-bg);  color: var(--hd-fg); }
    .st-NONE { background: #f1f5f9;       color: #94a3b8; }

    .legend-note {
      font-size: 6.5pt;
      color: var(--slate-500);
      font-weight: 600;
    }

    /* -------------------------------------------------------------------------
       SHARED TABLE STYLES
       ------------------------------------------------------------------------- */
    .table-wrap {
      width: 100%;
      flex: 1 1 auto;
    }

    .split-part-label {
      font-size: 7.4pt;
      font-weight: 800;
      color: var(--navy);
      background: var(--navy-soft);
      border: 1px solid #cbd5e1;
      border-bottom: none;
      padding: 3px 7px;
      margin-top: 8px;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .split-part-label:first-child {
      margin-top: 0;
    }

    table.att-table {
      width: 100%;
      table-layout: fixed;
      border-collapse: collapse;
      font-variant-numeric: tabular-nums;
      border: 1px solid #94a3b8;
    }

    table.att-table thead {
      display: table-header-group;
    }

    table.att-table tr {
      break-inside: avoid;
      page-break-inside: avoid;
    }

    table.att-table th {
      background: var(--navy);
      color: #ffffff;
      font-weight: 700;
      border: 1px solid #2b4c70;
      text-align: center;
      vertical-align: middle;
    }

    table.att-table td {
      border: 1px solid var(--slate-300);
      vertical-align: middle;
      color: var(--slate-900);
    }

    table.att-table tbody tr:nth-child(even) td {
      background-color: #fafcff;
    }

    table.att-table tfoot td {
      background: var(--navy-soft) !important;
      font-weight: 800;
      color: var(--navy);
      border-top: 1.5px solid var(--navy);
    }

    .text-left   { text-align: left !important; }
    .text-center { text-align: center !important; }
    .text-right  { text-align: right !important; }

    .badge {
      display: inline-block;
      font-weight: 800;
      border-radius: 2.5px;
      line-height: 1.15;
      letter-spacing: 0.02em;
    }

    .rate-high { color: var(--p-fg); font-weight: 800; }
    .rate-mid  { color: var(--l-fg); font-weight: 800; }
    .rate-low  { color: var(--a-fg); font-weight: 800; }

    /* -------------------------------------------------------------------------
       VIEW 1: DAILY REGISTER (283mm EXACT)
       ------------------------------------------------------------------------- */
    table.tbl-daily th {
      font-size: 7.4pt;
      padding: 5px 5px;
    }

    table.tbl-daily td {
      font-size: 7.7pt;
      padding: 4.5px 5px;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    table.tbl-daily .badge {
      font-size: 6.9pt;
      padding: 2px 6px;
      min-width: 56px;
      text-align: center;
    }

    .daily-name {
      font-weight: 700;
      color: var(--slate-900);
      font-size: 7.9pt;
    }

    .daily-uid {
      font-family: Consolas, 'Courier New', monospace;
      font-size: 7.4pt;
      font-weight: 600;
      color: var(--navy-mid);
    }

    .time-chip  { font-weight: 700; font-size: 7.6pt; color: var(--slate-900); }
    .time-muted { color: var(--slate-500); font-weight: 500; }

    /* -------------------------------------------------------------------------
       VIEW 2: WEEKLY MATRIX (283mm EXACT)
       ------------------------------------------------------------------------- */
    table.tbl-weekly th {
      font-size: 7.1pt;
      padding: 4.5px 3px;
      line-height: 1.25;
    }

    table.tbl-weekly th.th-sat { background: #1d4ed8; }
    table.tbl-weekly th.th-fri { background: #475569; }
    table.tbl-weekly th.th-sum { background: #163759; }

    table.tbl-weekly td {
      font-size: 7.1pt;
      padding: 3.5px 3px;
      text-align: center;
    }

    .wk-sub {
      display: block;
      font-size: 5.8pt;
      font-weight: 600;
      color: #cbd5e1;
      margin-top: 1px;
    }

    .wk-sub-sat { color: #fde68a; }

    .wk-person {
      text-align: left !important;
      padding-left: 5px !important;
      overflow: hidden;
    }

    .wk-name {
      font-weight: 700;
      font-size: 7.4pt;
      color: var(--slate-900);
      line-height: 1.15;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .wk-meta {
      font-size: 6.1pt;
      color: var(--slate-500);
      margin-top: 1px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .wk-cell {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 1.5px;
      line-height: 1.15;
    }

    .wk-cell .badge {
      font-size: 6.3pt;
      padding: 1px 5px;
      min-width: 24px;
    }

    .wk-times {
      font-size: 6.2pt;
      line-height: 1.2;
      color: var(--slate-700);
      white-space: nowrap;
    }

    .wk-in  { color: #0f766e; font-weight: 700; }
    .wk-out { color: var(--slate-600); font-weight: 600; }

    .cell-fri { background: #edf1f6 !important; color: var(--h-fg); }
    .cell-sat { background: #f5f9ff !important; }

    /* -------------------------------------------------------------------------
       VIEW 3: MONTHLY MATRIX (FULL 1-31 & SPLIT 1-15 / 16-31) — 283mm EXACT
       ------------------------------------------------------------------------- */
    table.tbl-monthly th {
      font-size: 5.9pt;
      padding: 2.5px 0.5px;
      line-height: 1.15;
    }

    table.tbl-monthly th.th-fri { background: #475569; }
    table.tbl-monthly th.th-sat { background: #1d4ed8; }
    table.tbl-monthly th.th-sum { background: #163759; font-size: 6pt; }

    .m-dow {
      display: block;
      font-size: 4.9pt;
      font-weight: 600;
      color: #cbd5e1;
      letter-spacing: -0.02em;
    }

    .m-dow-sat { color: #fde68a; }

    table.tbl-monthly td {
      padding: 1.8px 0.5px;
      text-align: center;
      line-height: 1.05;
      overflow: hidden;
    }

    table.tbl-monthly td.m-sl {
      font-size: 6.1pt;
      font-weight: 700;
      color: var(--slate-600);
    }

    table.tbl-monthly td.m-person {
      text-align: left;
      padding: 2px 3.5px;
    }

    .m-name {
      font-size: 6.2pt;
      font-weight: 700;
      color: var(--slate-900);
      line-height: 1.12;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .m-sub {
      font-size: 5.2pt;
      color: var(--slate-500);
      line-height: 1.1;
      margin-top: 1px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .m-cell {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      min-height: 20px;
    }

    table.tbl-monthly.no-times .m-cell {
      min-height: 14px;
    }

    .m-code {
      display: inline-block;
      font-size: 5.4pt;
      font-weight: 800;
      padding: 0.5px 2px;
      border-radius: 1.8px;
      line-height: 1.08;
      letter-spacing: -0.02em;
    }

    .m-t {
      display: block;
      font-size: 4.85pt;
      line-height: 1.08;
      letter-spacing: -0.03em;
      white-space: nowrap;
      font-weight: 600;
    }

    .m-t-in  { color: #0f766e; margin-top: 1px; }
    .m-t-out { color: #475569; }
    .m-sum   { font-size: 6.3pt; font-weight: 700; }
    .m-pct   { font-size: 6.2pt; font-weight: 800; }

    /* Split Month Enhanced Sizing (12.25mm – 13.0mm per day cell) */
    table.tbl-monthly-split th {
      font-size: 6.8pt;
      padding: 3.5px 1.5px;
    }

    table.tbl-monthly-split .m-dow {
      font-size: 5.6pt;
    }

    table.tbl-monthly-split .m-name { font-size: 7.2pt; }
    table.tbl-monthly-split .m-sub  { font-size: 5.9pt; }
    table.tbl-monthly-split .m-code { font-size: 6.2pt; padding: 1px 4px; }
    table.tbl-monthly-split .m-t    { font-size: 5.9pt; letter-spacing: -0.01em; }
    table.tbl-monthly-split .m-sum  { font-size: 7pt; }
    table.tbl-monthly-split .m-pct  { font-size: 7pt; }

    .m-hol-cell { background: #eef2f6 !important; color: #64748b; }
    .m-sat-cell { background: #f5f9ff !important; }

    /* -------------------------------------------------------------------------
       VIEW 4: YEARLY MATRIX (JAN - DEC) — 283mm EXACT
       ------------------------------------------------------------------------- */
    table.tbl-yearly th {
      font-size: 7pt;
      padding: 4.5px 2px;
      line-height: 1.2;
    }

    table.tbl-yearly th.th-sum { background: #163759; }

    table.tbl-yearly td {
      font-size: 7pt;
      padding: 4px 2px;
      text-align: center;
    }

    .yr-ratio {
      display: block;
      font-size: 7.2pt;
      font-weight: 800;
      color: var(--slate-900);
      line-height: 1.15;
    }

    .yr-pct {
      display: block;
      font-size: 6.1pt;
      font-weight: 700;
      line-height: 1.15;
      margin-top: 1px;
    }

    .yr-bar-track {
      width: 80%;
      height: 2.5px;
      background: #e2e8f0;
      border-radius: 2px;
      margin: 2px auto 0;
      overflow: hidden;
    }

    .yr-bar-fill {
      height: 100%;
      border-radius: 2px;
    }

    /* -------------------------------------------------------------------------
       BOTTOM SIGNATURE BLOCK & OFFICIAL FOOTER
       ------------------------------------------------------------------------- */
    .doc-footer {
      margin-top: auto;
      padding-top: 12px;
      break-inside: avoid;
      page-break-inside: avoid;
    }

    .sig-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 28px;
      padding: 0 18px;
      margin-bottom: 8px;
    }

    .sig-box { text-align: center; }

    .sig-line {
      height: 20px;
      border-bottom: 1px solid var(--slate-700);
      margin-bottom: 4px;
    }

    .sig-role {
      font-size: 7.7pt;
      font-weight: 800;
      color: var(--navy);
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .sig-sub {
      font-size: 6.5pt;
      color: var(--slate-500);
      margin-top: 1px;
    }

    .foot-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-top: 1px solid var(--slate-200);
      padding-top: 4px;
      font-size: 6.3pt;
      color: var(--slate-500);
    }

    .empty-state {
      text-align: center;
      padding: 20px;
      font-size: 8.5pt;
      color: var(--slate-500);
    }

    /* -------------------------------------------------------------------------
       STRICT A4 LANDSCAPE PRINT OVERRIDES
       ------------------------------------------------------------------------- */
    @media print {
      html, body {
        width: 100%;
        height: auto;
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
      }

      .no-print {
        display: none !important;
      }

      .stage {
        padding: 0 !important;
        margin: 0 !important;
        gap: 0 !important;
        overflow: visible !important;
        display: block !important;
      }

      .sheet {
        width: 100% !important;
        min-height: 194mm !important;
        padding: 0 !important;
        margin: 0 !important;
        border: none !important;
        border-radius: 0 !important;
        box-shadow: none !important;
      }

      .sheet + .sheet {
        page-break-before: always;
        break-before: page;
      }
    }
  </style>
</head>
<body>
  {{-- SCREEN-ONLY TOP TOOLBAR --}}
  <header class="toolbar no-print" role="region" aria-label="Print Controls">
    <div class="toolbar-inner">
      <div class="toolbar-left">
        <a class="back-btn" href="{{ route('attendance.print.index') }}">&larr; Back to Print Center</a>
        <span class="toolbar-badge">A4 Landscape · 297×210mm</span>
        <span class="toolbar-badge">{{ ucfirst($period) }} · {{ $isTeacher ? 'Teachers & Staff' : 'Students' }}</span>
      </div>

      <div class="toolbar-controls">
        @if ($period !== 'yearly')
          <label class="toggle-pill" for="toggleTimes">
            <input type="checkbox" id="toggleTimes" {{ $showTimes ? 'checked' : '' }} data-toggle-url="{{ $toggleTimesUrl }}" />
            <span>Show In/Out Times</span>
          </label>
        @endif

        @if ($period === 'monthly')
          <div class="seg-group" role="group" aria-label="Monthly Layout">
            <a class="seg-link {{ $monthLayout === 'full' ? 'active' : '' }}" href="{{ $fullMonthUrl }}">Full 1–31</a>
            <a class="seg-link {{ $monthLayout === 'split' ? 'active' : '' }}" href="{{ $splitMonthUrl }}">Split 1–15 / 16–31</a>
          </div>
        @endif

        <button type="button" class="print-btn" onclick="window.print()">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="6 9 6 2 18 2 18 9"></polyline>
            <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
            <rect x="6" y="14" width="12" height="8"></rect>
          </svg>
          <span>Print / Save A4 Landscape PDF</span>
        </button>

        <a class="dl-btn" href="{{ $downloadPdfUrl }}">Download Raw PDF</a>
      </div>
    </div>
  </header>

  {{-- A4 LANDSCAPE SHEET STAGE --}}
  <main class="stage">
    <div class="sheet-caption no-print">
      <span>Live Print Preview — <strong>A4 Landscape (297mm × 210mm)</strong> · 7mm margins (283mm printable width)</span>
      <span>Tip: Press Ctrl+P or click "Print / Save A4 Landscape PDF" with Background Graphics enabled</span>
    </div>

    @forelse ($groups as $groupIndex => $group)
      @php
        $groupHeading = trim((string) ($group['heading'] ?? ''));
        $groupSubheading = trim((string) ($group['subheading'] ?? ''));
        $rows = $group['rows'] ?? [];
      @endphp
      <article class="sheet">
        <div class="sheet-body">
          {{-- OFFICIAL SCHOOL HEADER --}}
          <div class="doc-header">
            <div class="school-crest" aria-hidden="true">
              <svg width="40" height="40" viewBox="0 0 48 48" fill="none">
                <circle cx="24" cy="24" r="22" fill="#0f2942" stroke="#1e3a5f" stroke-width="2"/>
                <circle cx="24" cy="24" r="18" fill="none" stroke="#93c5fd" stroke-width="1" stroke-dasharray="2 2"/>
                <path d="M13 21L24 14L35 21L24 27L13 21Z" fill="#38bdf8"/>
                <path d="M17 24.5V31.5C17 31.5 20 34 24 34C28 34 31 31.5 31 31.5V24.5L24 28.5L17 24.5Z" fill="#ffffff"/>
                <line x1="35" y1="21" x2="35" y2="30" stroke="#fde047" stroke-width="2" stroke-linecap="round"/>
                <circle cx="35" cy="31" r="1.8" fill="#fde047"/>
              </svg>
            </div>

            <div class="school-center">
              <div class="school-name">{{ $schoolName }}</div>
              @if ($contactLine !== '')
                <div class="school-contact">{{ $contactLine }}</div>
              @endif
              <div class="report-title-row">
                <span class="report-title">{{ $title }}</span>
                @if ($subtitle !== '')
                  <span class="report-subtitle">{{ $subtitle }}</span>
                @endif
              </div>
            </div>

            <div class="doc-meta">
              <div><strong>Page Format:</strong> A4 Landscape</div>
              @if ($generatedAt !== '')
                <div><strong>Generated:</strong> {{ $generatedAt }}</div>
              @endif
              <div><strong>Printed By:</strong> {{ $generatedBy }}</div>
            </div>
          </div>

          {{-- OPTIONAL GROUP BANNER (E.G. CLASS / SECTION OR STAFF GROUP) --}}
          @if ($groupHeading !== '')
            <div class="group-banner">
              <span class="group-banner-title">{{ $groupHeading }}</span>
              @if ($groupSubheading !== '')
                <span class="group-banner-sub">{{ $groupSubheading }}</span>
              @endif
            </div>
          @endif

          {{-- KPI SUMMARY STRIP (FIRST SHEET) --}}
          @if ($groupIndex === 0 && ! empty($kpis))
            <section class="kpi-strip" aria-label="Attendance Summary Metrics">
              @foreach ($kpis as $kpi)
                <div class="kpi-card {{ $kpiToneClass($kpi['tone'] ?? null) }}">
                  <span class="kpi-label">{{ $kpi['label'] ?? '' }}</span>
                  <span class="kpi-value">{{ $kpi['value'] ?? '0' }}</span>
                </div>
              @endforeach
            </section>
          @endif

          {{-- COLOR-CODED LEGEND BAR --}}
          <section class="legend-bar" aria-label="Status Legend">
            <div class="legend-items">
              <span class="legend-chip"><span class="code-dot st-P">P</span> Present</span>
              <span class="legend-chip"><span class="code-dot st-L">L</span> Late</span>
              <span class="legend-chip"><span class="code-dot st-A">A</span> Absent</span>
              <span class="legend-chip"><span class="code-dot st-LV">LV</span> Leave</span>
              <span class="legend-chip"><span class="code-dot st-H">H</span> Holiday</span>
              <span class="legend-chip"><span class="code-dot st-INC">INC</span> Incomplete (No Out)</span>
            </div>
            <div class="legend-note">
              12-Hour AM/PM Format &nbsp;·&nbsp; Blue Header: Half-Day &nbsp;·&nbsp; Shaded: Holiday
            </div>
          </section>

          {{-- ================================================================
               DYNAMIC TABLE BODY BY PERIOD
               ================================================================ --}}
          <section class="table-wrap">
            @if ($period === 'daily')
              {{-- VIEW 1: DAILY LANDSCAPE REGISTER (283mm EXACT) --}}
              <table class="att-table tbl-daily">
                @if ($showTimes)
                  <colgroup>
                    <col style="width: 10mm;" />
                    <col style="width: 22mm;" />
                    <col style="width: 48mm;" />
                    <col style="width: 36mm;" />
                    <col style="width: 36mm;" />
                    <col style="width: 22mm;" />
                    <col style="width: 21mm;" />
                    <col style="width: 21mm;" />
                    <col style="width: 18mm;" />
                    <col style="width: 21mm;" />
                    <col style="width: 28mm;" />
                  </colgroup>
                @else
                  <colgroup>
                    <col style="width: 12mm;" />
                    <col style="width: 26mm;" />
                    <col style="width: 62mm;" />
                    <col style="width: 48mm;" />
                    <col style="width: 45mm;" />
                    <col style="width: 26mm;" />
                    <col style="width: 26mm;" />
                    <col style="width: 38mm;" />
                  </colgroup>
                @endif
                <thead>
                  <tr>
                    <th>SL</th>
                    <th>ID</th>
                    <th class="text-left" style="padding-left:6px;">{{ $isTeacher ? 'Teacher / Staff Name' : 'Student Name' }}</th>
                    <th class="text-left" style="padding-left:6px;">{{ $isTeacher ? 'Designation' : 'Roll & Section' }}</th>
                    <th>Shift</th>
                    <th>Status</th>
                    @if ($showTimes)
                      <th>Check-In</th>
                      <th>Check-Out</th>
                      <th>Work Hrs</th>
                    @endif
                    <th>Late / Early</th>
                    <th class="text-left" style="padding-left:6px;">Remarks</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($rows as $row)
                    @php
                      $code = strtoupper((string) ($row['code'] ?? ''));
                      $statusLabel = (string) ($row['status'] ?? ($code !== '' ? $code : '—'));
                      $inVal = $cleanTime($row['check_in'] ?? '');
                      $outVal = $cleanTime($row['check_out'] ?? '');
                    @endphp
                    <tr>
                      <td class="text-center"><strong>{{ $row['sl'] ?? '' }}</strong></td>
                      <td class="text-center daily-uid">{{ $row['uid'] ?? '' }}</td>
                      <td class="text-left daily-name">{{ $row['name'] ?? '' }}</td>
                      <td class="text-left">{{ $row['meta'] ?? '' }}</td>
                      <td class="text-center" style="font-size: 7.1pt; color: var(--slate-600);">{{ $row['shift'] ?? '—' }}</td>
                      <td class="text-center"><span class="badge {{ $statusBadgeClass($code) }}">{{ $statusLabel }}</span></td>
                      @if ($showTimes)
                        <td class="text-center"><span class="{{ $inVal !== '' ? 'time-chip' : 'time-muted' }}">{{ $inVal !== '' ? $inVal : '—' }}</span></td>
                        <td class="text-center"><span class="{{ $outVal !== '' ? 'time-chip' : 'time-muted' }}">{{ $outVal !== '' ? $outVal : '—' }}</span></td>
                        <td class="text-center">{{ ($row['work_hours'] ?? '') !== '' ? $row['work_hours'] : '—' }}</td>
                      @endif
                      <td class="text-center">{{ ($row['late_early'] ?? '') !== '' ? $row['late_early'] : '—' }}</td>
                      <td class="text-left" style="font-size: 7.1pt; color: var(--slate-700);">{{ $row['remarks'] ?? '' }}</td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="{{ $showTimes ? 11 : 8 }}" class="empty-state">No attendance records found for this date.</td>
                    </tr>
                  @endforelse
                </tbody>
              </table>

            @elseif ($period === 'weekly')
              {{-- VIEW 2: WEEKLY MATRIX (SAT - FRI, 283mm EXACT) --}}
              @php
                $days = $group['days'] ?? [];
                $dayCount = max(1, count($days));
                $dayColW = number_format(187.0 / $dayCount, 2, '.', '');
              @endphp
              <table class="att-table tbl-weekly">
                <colgroup>
                  <col style="width: 6mm;" />
                  <col style="width: 48mm;" />
                  @foreach ($days as $dMeta)
                    <col style="width: {{ $dayColW }}mm;" />
                  @endforeach
                  <col style="width: 10mm;" />
                  <col style="width: 10mm;" />
                  <col style="width: 10mm;" />
                  <col style="width: 12mm;" />
                </colgroup>
                <thead>
                  <tr>
                    <th>SL</th>
                    <th class="text-left" style="padding-left:5px;">{{ $isTeacher ? 'Teacher / Staff Name & ID' : 'Student Name & ID' }}</th>
                    @foreach ($days as $dMeta)
                      @php
                        $isHol = ! empty($dMeta['is_holiday']);
                        $isHalf = ! empty($dMeta['is_half_day']);
                        $thCls = $isHol ? 'th-fri' : ($isHalf ? 'th-sat' : '');
                        $subLabel = $isHol ? ($dMeta['holiday_title'] ?? 'Holiday') : ($isHalf ? 'Half-Day' : 'Full Day');
                      @endphp
                      <th class="{{ $thCls }}">
                        {{ $dMeta['dow'] ?? '' }} {{ $dMeta['day_num'] ?? '' }}
                        <span class="wk-sub {{ $isHalf && ! $isHol ? 'wk-sub-sat' : '' }}">{{ $subLabel }}</span>
                      </th>
                    @endforeach
                    <th class="th-sum">Att</th>
                    <th class="th-sum">Late</th>
                    <th class="th-sum">Abs</th>
                    <th class="th-sum">Rate%</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($rows as $row)
                    @php
                      $cells = $row['cells'] ?? [];
                      $sum = $row['summary'] ?? [];
                      $rateVal = $sum['rate'] ?? 0;
                    @endphp
                    <tr>
                      <td class="text-center"><strong>{{ $row['sl'] ?? '' }}</strong></td>
                      <td class="wk-person">
                        <div class="wk-name">{{ $row['name'] ?? '' }}</div>
                        <div class="wk-meta">{{ $row['uid'] ?? '' }}@if (! empty($row['meta'])) &nbsp;·&nbsp; {{ $row['meta'] }}@endif</div>
                      </td>
                      @foreach ($cells as $cell)
                        @php
                          $cCode = strtoupper((string) ($cell['code'] ?? '—'));
                          $cHol = ! empty($cell['is_holiday']) || $cCode === 'H';
                          $cHalf = ! empty($cell['is_half_day']);
                          $tdCls = $cHol ? 'cell-fri' : ($cHalf ? 'cell-sat' : '');
                          $cIn = $cleanTime($cell['in'] ?? '');
                          $cOut = $cleanTime($cell['out'] ?? '');
                        @endphp
                        <td class="{{ $tdCls }}">
                          <div class="wk-cell">
                            <span class="badge {{ $statusBadgeClass($cCode) }}">{{ $cCode !== '' ? $cCode : '—' }}</span>
                            @if ($showTimes)
                              @if ($cHol)
                                <span class="wk-times" style="color:#64748b;">Holiday</span>
                              @elseif ($cIn !== '' || $cOut !== '')
                                <div class="wk-times">
                                  <span class="wk-in">{{ $cIn !== '' ? $cIn : '—' }}</span><br/>
                                  <span class="wk-out">{{ $cOut !== '' ? $cOut : ($cCode === 'INC' ? 'No Out' : '—') }}</span>
                                </div>
                              @else
                                <span class="wk-times" style="color:#94a3b8;">{{ $cCode === 'LV' ? 'Leave' : '—' }}</span>
                              @endif
                            @endif
                          </div>
                        </td>
                      @endforeach
                      <td style="font-weight:800; color:var(--p-fg);">{{ $sum['attended'] ?? 0 }}</td>
                      <td style="font-weight:700; color:{{ ((int) ($sum['late'] ?? 0)) > 0 ? 'var(--l-fg)' : 'var(--slate-500)' }};">{{ $sum['late'] ?? 0 }}</td>
                      <td style="font-weight:700; color:{{ ((int) ($sum['absent'] ?? 0)) > 0 ? 'var(--a-fg)' : 'var(--slate-500)' }};">{{ $sum['absent'] ?? 0 }}</td>
                      <td class="{{ $rateClass($rateVal) }}">{{ $formatRate($rateVal, 0) }}</td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="{{ 6 + $dayCount }}" class="empty-state">No weekly attendance records found.</td>
                    </tr>
                  @endforelse
                </tbody>
              </table>

            @elseif ($period === 'monthly')
              @php
                $days = $group['days'] ?? [];
                $dayCount = count($days);
              @endphp

              @if ($monthLayout === 'split' && $dayCount > 15)
                {{-- VIEW 3B: MONTHLY SPLIT (PART 1: DAYS 01-15 & PART 2: DAYS 16-END) — 283mm EXACT --}}
                @php
                  $part1Days = array_slice($days, 0, 15);
                  $part2Days = array_slice($days, 15);
                  $p1Count = max(1, count($part1Days));
                  $p2Count = max(1, count($part2Days));
                  $p1ColW = number_format(195.0 / $p1Count, 2, '.', '');
                  $p2ColW = number_format(196.0 / $p2Count, 2, '.', '');
                @endphp

                <div class="split-part-label">Part 1 — Days 01 to 15</div>
                <table class="att-table tbl-monthly tbl-monthly-split {{ $showTimes ? '' : 'no-times' }}">
                  <colgroup>
                    <col style="width: 6mm;" />
                    <col style="width: 46mm;" />
                    @foreach ($part1Days as $dMeta)
                      <col style="width: {{ $p1ColW }}mm;" />
                    @endforeach
                    <col style="width: 9mm;" />
                    <col style="width: 9mm;" />
                    <col style="width: 9mm;" />
                    <col style="width: 9mm;" />
                  </colgroup>
                  <thead>
                    <tr>
                      <th>#</th>
                      <th class="text-left" style="padding-left:4px;">{{ $isTeacher ? 'Teacher / Staff Name' : 'Student Name' }}</th>
                      @foreach ($part1Days as $dMeta)
                        @php
                          $isHol = ! empty($dMeta['is_holiday']);
                          $isHalf = ! empty($dMeta['is_half_day']);
                          $thCls = $isHol ? 'th-fri' : ($isHalf ? 'th-sat' : '');
                        @endphp
                        <th class="{{ $thCls }}" title="{{ $dMeta['holiday_title'] ?? ($dMeta['date'] ?? '') }}">
                          {{ $dMeta['day_num'] ?? '' }}<span class="m-dow {{ $isHalf && ! $isHol ? 'm-dow-sat' : '' }}">{{ $dMeta['dow'] ?? '' }}</span>
                        </th>
                      @endforeach
                      <th class="th-sum">P</th>
                      <th class="th-sum">L</th>
                      <th class="th-sum">A</th>
                      <th class="th-sum">LV</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($rows as $row)
                      @php
                        $p1Cells = array_slice($row['cells'] ?? [], 0, 15);
                        $p1P = 0; $p1L = 0; $p1A = 0; $p1LV = 0;
                        foreach ($p1Cells as $cItem) {
                            $cc = strtoupper((string) ($cItem['code'] ?? ''));
                            if ($cc === 'P') { $p1P++; }
                            elseif ($cc === 'L') { $p1L++; }
                            elseif ($cc === 'A') { $p1A++; }
                            elseif ($cc === 'LV') { $p1LV++; }
                        }
                      @endphp
                      <tr>
                        <td class="m-sl">{{ $row['sl'] ?? '' }}</td>
                        <td class="m-person">
                          <div class="m-name">{{ $row['name'] ?? '' }}</div>
                          <div class="m-sub">{{ $row['uid'] ?? '' }}@if (! empty($row['meta'])) · {{ $row['meta'] }}@endif</div>
                        </td>
                        @foreach ($p1Cells as $cell)
                          @php
                            $cCode = strtoupper((string) ($cell['code'] ?? '—'));
                            $cHol = ! empty($cell['is_holiday']) || $cCode === 'H';
                            $cHalf = ! empty($cell['is_half_day']);
                            $tdCls = $cHol ? 'm-hol-cell' : ($cHalf ? 'm-sat-cell' : '');
                            $inTxt = $cleanTime($cell['in_compact'] ?? $cell['in'] ?? '');
                            $outTxt = $cleanTime($cell['out_compact'] ?? $cell['out'] ?? '');
                          @endphp
                          <td class="{{ $tdCls }}">
                            <div class="m-cell">
                              <span class="m-code {{ $statusBadgeClass($cCode) }}">{{ $cCode !== '' ? $cCode : '—' }}</span>
                              @if ($showTimes && ! $cHol && ($inTxt !== '' || $outTxt !== '' || $cCode === 'INC'))
                                <span class="m-t m-t-in">{{ $inTxt !== '' ? $inTxt : '—' }}</span>
                                <span class="m-t m-t-out">{{ $outTxt !== '' ? $outTxt : '—' }}</span>
                              @endif
                            </div>
                          </td>
                        @endforeach
                        <td class="m-sum" style="color:var(--p-fg);">{{ $p1P }}</td>
                        <td class="m-sum" style="color:{{ $p1L > 0 ? 'var(--l-fg)' : 'var(--slate-500)' }};">{{ $p1L }}</td>
                        <td class="m-sum" style="color:{{ $p1A > 0 ? 'var(--a-fg)' : 'var(--slate-500)' }};">{{ $p1A }}</td>
                        <td class="m-sum" style="color:{{ $p1LV > 0 ? 'var(--lv-fg)' : 'var(--slate-500)' }};">{{ $p1LV }}</td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="{{ 6 + $p1Count }}" class="empty-state">No monthly attendance records found.</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>

                <div class="split-part-label">Part 2 — Days 16 to {{ $dayCount }} &amp; Full Month Totals</div>
                <table class="att-table tbl-monthly tbl-monthly-split {{ $showTimes ? '' : 'no-times' }}">
                  <colgroup>
                    <col style="width: 6mm;" />
                    <col style="width: 42mm;" />
                    @foreach ($part2Days as $dMeta)
                      <col style="width: {{ $p2ColW }}mm;" />
                    @endforeach
                    <col style="width: 7.5mm;" />
                    <col style="width: 7mm;" />
                    <col style="width: 7mm;" />
                    <col style="width: 7.5mm;" />
                    <col style="width: 10mm;" />
                  </colgroup>
                  <thead>
                    <tr>
                      <th>#</th>
                      <th class="text-left" style="padding-left:4px;">{{ $isTeacher ? 'Teacher / Staff Name' : 'Student Name' }}</th>
                      @foreach ($part2Days as $dMeta)
                        @php
                          $isHol = ! empty($dMeta['is_holiday']);
                          $isHalf = ! empty($dMeta['is_half_day']);
                          $thCls = $isHol ? 'th-fri' : ($isHalf ? 'th-sat' : '');
                        @endphp
                        <th class="{{ $thCls }}" title="{{ $dMeta['holiday_title'] ?? ($dMeta['date'] ?? '') }}">
                          {{ $dMeta['day_num'] ?? '' }}<span class="m-dow {{ $isHalf && ! $isHol ? 'm-dow-sat' : '' }}">{{ $dMeta['dow'] ?? '' }}</span>
                        </th>
                      @endforeach
                      <th class="th-sum">P</th>
                      <th class="th-sum">L</th>
                      <th class="th-sum">A</th>
                      <th class="th-sum">LV</th>
                      <th class="th-sum">%</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($rows as $row)
                      @php
                        $p2Cells = array_slice($row['cells'] ?? [], 15);
                        $sum = $row['summary'] ?? [];
                        $rateVal = $sum['rate'] ?? 0;
                      @endphp
                      <tr>
                        <td class="m-sl">{{ $row['sl'] ?? '' }}</td>
                        <td class="m-person">
                          <div class="m-name">{{ $row['name'] ?? '' }}</div>
                          <div class="m-sub">{{ $row['uid'] ?? '' }}@if (! empty($row['meta'])) · {{ $row['meta'] }}@endif</div>
                        </td>
                        @foreach ($p2Cells as $cell)
                          @php
                            $cCode = strtoupper((string) ($cell['code'] ?? '—'));
                            $cHol = ! empty($cell['is_holiday']) || $cCode === 'H';
                            $cHalf = ! empty($cell['is_half_day']);
                            $tdCls = $cHol ? 'm-hol-cell' : ($cHalf ? 'm-sat-cell' : '');
                            $inTxt = $cleanTime($cell['in_compact'] ?? $cell['in'] ?? '');
                            $outTxt = $cleanTime($cell['out_compact'] ?? $cell['out'] ?? '');
                          @endphp
                          <td class="{{ $tdCls }}">
                            <div class="m-cell">
                              <span class="m-code {{ $statusBadgeClass($cCode) }}">{{ $cCode !== '' ? $cCode : '—' }}</span>
                              @if ($showTimes && ! $cHol && ($inTxt !== '' || $outTxt !== '' || $cCode === 'INC'))
                                <span class="m-t m-t-in">{{ $inTxt !== '' ? $inTxt : '—' }}</span>
                                <span class="m-t m-t-out">{{ $outTxt !== '' ? $outTxt : '—' }}</span>
                              @endif
                            </div>
                          </td>
                        @endforeach
                        <td class="m-sum" style="color:var(--p-fg);">{{ $sum['present'] ?? 0 }}</td>
                        <td class="m-sum" style="color:{{ ((int) ($sum['late'] ?? 0)) > 0 ? 'var(--l-fg)' : 'var(--slate-500)' }};">{{ $sum['late'] ?? 0 }}</td>
                        <td class="m-sum" style="color:{{ ((int) ($sum['absent'] ?? 0)) > 0 ? 'var(--a-fg)' : 'var(--slate-500)' }};">{{ $sum['absent'] ?? 0 }}</td>
                        <td class="m-sum" style="color:{{ ((int) ($sum['leave'] ?? 0)) > 0 ? 'var(--lv-fg)' : 'var(--slate-500)' }};">{{ $sum['leave'] ?? 0 }}</td>
                        <td class="m-pct {{ $rateClass($rateVal) }}">{{ $formatRate($rateVal, 1) }}</td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="{{ 7 + $p2Count }}" class="empty-state">No monthly attendance records found.</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>
              @else
                {{-- VIEW 3A: MONTHLY FULL 1-31 MATRIX (283mm EXACT: 5.0 + 35.5 + 210.0 + 32.5 = 283.0mm) --}}
                @php
                  $safeDayCount = max(1, $dayCount);
                  $dayColW = number_format(210.0 / $safeDayCount, 3, '.', '');
                @endphp
                <table class="att-table tbl-monthly {{ $showTimes ? '' : 'no-times' }}">
                  <colgroup>
                    <col style="width: 5.0mm;" />
                    <col style="width: 35.5mm;" />
                    @foreach ($days as $dMeta)
                      <col style="width: {{ $dayColW }}mm;" />
                    @endforeach
                    <col style="width: 6.0mm;" />
                    <col style="width: 5.5mm;" />
                    <col style="width: 5.5mm;" />
                    <col style="width: 6.0mm;" />
                    <col style="width: 9.5mm;" />
                  </colgroup>
                  <thead>
                    <tr>
                      <th>#</th>
                      <th class="text-left" style="padding-left:3.5px;">{{ $isTeacher ? 'Teacher / Staff Name' : 'Student Name' }}</th>
                      @foreach ($days as $dMeta)
                        @php
                          $isHol = ! empty($dMeta['is_holiday']);
                          $isHalf = ! empty($dMeta['is_half_day']);
                          $thCls = $isHol ? 'th-fri' : ($isHalf ? 'th-sat' : '');
                        @endphp
                        <th class="{{ $thCls }}" title="{{ $dMeta['holiday_title'] ?? ($dMeta['date'] ?? '') }}">
                          {{ $dMeta['day_num'] ?? '' }}<span class="m-dow {{ $isHalf && ! $isHol ? 'm-dow-sat' : '' }}">{{ $dMeta['dow'] ?? '' }}</span>
                        </th>
                      @endforeach
                      <th class="th-sum">P</th>
                      <th class="th-sum">L</th>
                      <th class="th-sum">A</th>
                      <th class="th-sum">LV</th>
                      <th class="th-sum">%</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($rows as $row)
                      @php
                        $cells = $row['cells'] ?? [];
                        $sum = $row['summary'] ?? [];
                        $rateVal = $sum['rate'] ?? 0;
                      @endphp
                      <tr>
                        <td class="m-sl">{{ $row['sl'] ?? '' }}</td>
                        <td class="m-person">
                          <div class="m-name" title="{{ $row['name'] ?? '' }}">{{ $row['name'] ?? '' }}</div>
                          <div class="m-sub">{{ $row['uid'] ?? '' }}@if (! empty($row['meta'])) · {{ $row['meta'] }}@endif</div>
                        </td>
                        @foreach ($cells as $cell)
                          @php
                            $cCode = strtoupper((string) ($cell['code'] ?? '—'));
                            $cHol = ! empty($cell['is_holiday']) || $cCode === 'H';
                            $cHalf = ! empty($cell['is_half_day']);
                            $tdCls = $cHol ? 'm-hol-cell' : ($cHalf ? 'm-sat-cell' : '');
                            $dispCode = $cCode === 'INC' ? 'IC' : ($cCode !== '' ? $cCode : '—');
                            $inTxt = $cleanTime($cell['in_compact'] ?? $cell['in'] ?? '');
                            $outTxt = $cleanTime($cell['out_compact'] ?? $cell['out'] ?? '');
                          @endphp
                          <td class="{{ $tdCls }}">
                            <div class="m-cell">
                              <span class="m-code {{ $statusBadgeClass($cCode) }}">{{ $dispCode }}</span>
                              @if ($showTimes && ! $cHol && ($inTxt !== '' || $outTxt !== '' || $cCode === 'INC'))
                                <span class="m-t m-t-in">{{ $inTxt !== '' ? $inTxt : '—' }}</span>
                                <span class="m-t m-t-out">{{ $outTxt !== '' ? $outTxt : '—' }}</span>
                              @endif
                            </div>
                          </td>
                        @endforeach
                        <td class="m-sum" style="color:var(--p-fg);">{{ $sum['present'] ?? 0 }}</td>
                        <td class="m-sum" style="color:{{ ((int) ($sum['late'] ?? 0)) > 0 ? 'var(--l-fg)' : 'var(--slate-500)' }};">{{ $sum['late'] ?? 0 }}</td>
                        <td class="m-sum" style="color:{{ ((int) ($sum['absent'] ?? 0)) > 0 ? 'var(--a-fg)' : 'var(--slate-500)' }};">{{ $sum['absent'] ?? 0 }}</td>
                        <td class="m-sum" style="color:{{ ((int) ($sum['leave'] ?? 0)) > 0 ? 'var(--lv-fg)' : 'var(--slate-500)' }};">{{ $sum['leave'] ?? 0 }}</td>
                        <td class="m-pct {{ $rateClass($rateVal) }}">{{ $formatRate($rateVal, 1) }}</td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="{{ 7 + $safeDayCount }}" class="empty-state">No monthly attendance records found.</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>
              @endif

            @elseif ($period === 'yearly')
              {{-- VIEW 4: YEARLY MATRIX (JAN - DEC, 283mm EXACT: 6 + 46 + 186 + 45 = 283mm) --}}
              @php
                $months = $group['months'] ?? [];
                $mCount = max(1, count($months));
                $mColW = number_format(186.0 / $mCount, 2, '.', '');
              @endphp
              <table class="att-table tbl-yearly">
                <colgroup>
                  <col style="width: 6mm;" />
                  <col style="width: 46mm;" />
                  @foreach ($months as $mMeta)
                    <col style="width: {{ $mColW }}mm;" />
                  @endforeach
                  <col style="width: 9mm;" />
                  <col style="width: 8mm;" />
                  <col style="width: 8mm;" />
                  <col style="width: 8mm;" />
                  <col style="width: 12mm;" />
                </colgroup>
                <thead>
                  <tr>
                    <th>SL</th>
                    <th class="text-left" style="padding-left:5px;">{{ $isTeacher ? 'Teacher / Staff Name & ID' : 'Student Name & ID' }}</th>
                    @foreach ($months as $mMeta)
                      <th>
                        {{ $mMeta['short'] ?? '' }}
                        <span class="wk-sub">{{ $mMeta['working_days'] ?? 0 }}d</span>
                      </th>
                    @endforeach
                    <th class="th-sum">Tot P</th>
                    <th class="th-sum">L</th>
                    <th class="th-sum">A</th>
                    <th class="th-sum">LV</th>
                    <th class="th-sum">Annual %</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($rows as $row)
                    @php
                      $cells = $row['cells'] ?? [];
                      $sum = $row['summary'] ?? [];
                      $annRate = $sum['rate'] ?? 0;
                    @endphp
                    <tr>
                      <td class="text-center"><strong>{{ $row['sl'] ?? '' }}</strong></td>
                      <td class="wk-person">
                        <div class="wk-name">{{ $row['name'] ?? '' }}</div>
                        <div class="wk-meta">{{ $row['uid'] ?? '' }}@if (! empty($row['meta'])) &nbsp;·&nbsp; {{ $row['meta'] }}@endif</div>
                      </td>
                      @foreach ($cells as $mCell)
                        @php
                          $mAtt = (int) ($mCell['attended'] ?? 0);
                          $mWork = (int) ($mCell['working'] ?? 0);
                          $mRate = $mCell['rate'] ?? 0;
                          $mNum = is_numeric($mRate) ? (float) $mRate : (float) preg_replace('/[^0-9.]/', '', (string) $mRate);
                        @endphp
                        <td>
                          @if ($mWork > 0)
                            <span class="yr-ratio">{{ $mAtt }}/{{ $mWork }}</span>
                            <span class="yr-pct {{ $rateClass($mNum) }}">{{ number_format($mNum, 0) }}%</span>
                            <div class="yr-bar-track"><div class="yr-bar-fill" style="width:{{ min(100, max(0, round($mNum))) }}%; background:{{ $barColor($mNum) }};"></div></div>
                          @else
                            <span style="color:var(--slate-500);">—</span>
                          @endif
                        </td>
                      @endforeach
                      <td style="font-weight:800; color:var(--p-fg);">{{ $sum['present'] ?? 0 }}</td>
                      <td style="font-weight:700; color:{{ ((int) ($sum['late'] ?? 0)) > 0 ? 'var(--l-fg)' : 'var(--slate-500)' }};">{{ $sum['late'] ?? 0 }}</td>
                      <td style="font-weight:700; color:{{ ((int) ($sum['absent'] ?? 0)) > 0 ? 'var(--a-fg)' : 'var(--slate-500)' }};">{{ $sum['absent'] ?? 0 }}</td>
                      <td style="font-weight:700; color:{{ ((int) ($sum['leave'] ?? 0)) > 0 ? 'var(--lv-fg)' : 'var(--slate-500)' }};">{{ $sum['leave'] ?? 0 }}</td>
                      <td class="{{ $rateClass($annRate) }}" style="font-size:7.5pt;">{{ $formatRate($annRate, 1) }}</td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="{{ 7 + $mCount }}" class="empty-state">No yearly attendance records found.</td>
                    </tr>
                  @endforelse
                </tbody>
              </table>
            @endif
          </section>

          {{-- BOTTOM 3-COLUMN SIGNATURE BLOCK --}}
          <footer class="doc-footer">
            <div class="sig-grid">
              <div class="sig-box">
                <div class="sig-line"></div>
                <div class="sig-role">Prepared By</div>
                <div class="sig-sub">{{ $isTeacher ? 'Attendance Officer / Office Assistant' : 'Class Teacher' }}</div>
              </div>
              <div class="sig-box">
                <div class="sig-line"></div>
                <div class="sig-role">Headmaster</div>
                <div class="sig-sub">{{ $schoolName }}</div>
              </div>
              <div class="sig-box">
                <div class="sig-line"></div>
                <div class="sig-role">Principal</div>
                <div class="sig-sub">{{ $schoolName }}</div>
              </div>
            </div>
            <div class="foot-bar">
              <span>{{ $schoolName }} &nbsp;·&nbsp; Official Attendance Register (A4 Landscape)</span>
              <span>Sheet {{ $groupIndex + 1 }} of {{ $totalGroups }}</span>
            </div>
          </footer>
        </div>
      </article>
    @empty
      <article class="sheet">
        <div class="sheet-body">
          <div class="doc-header">
            <div class="school-crest" aria-hidden="true"></div>
            <div class="school-center">
              <div class="school-name">{{ $schoolName }}</div>
              <div class="report-title-row">
                <span class="report-title">{{ $title }}</span>
              </div>
            </div>
            <div class="doc-meta">
              <div><strong>Page Format:</strong> A4 Landscape</div>
            </div>
          </div>
          <div class="empty-state">No attendance records available for the selected filter.</div>
        </div>
      </article>
    @endforelse
  </main>

  <script>
    (function () {
      const toggle = document.getElementById('toggleTimes');
      if (toggle) {
        toggle.addEventListener('change', function () {
          const url = toggle.getAttribute('data-toggle-url');
          if (url) {
            window.location.href = url;
          }
        });
      }
      @if ($autoPrint)
        window.addEventListener('load', function () {
          setTimeout(function () {
            window.print();
          }, 250);
        });
      @endif
    })();
  </script>
</body>
</html>
