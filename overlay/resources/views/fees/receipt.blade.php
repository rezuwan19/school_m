{{-- 80mm Thermal POS Guardian Receipt — tuned for Xprinter XP-Q807K (80mm roll, 72mm printable, auto/partial cutter) --}}
@php
  $receiptItems = $rows ?? collect([['payment' => $p, 'summary' => $summary ?? ['due' => 0, 'waived' => 0, 'late_fee' => 0]]]);
  $grandTotal = $grandTotal ?? round((float) $receiptItems->sum(fn ($r) => (float) $r['payment']->amount), 2);
  $totalRemaining = round($receiptItems->sum(fn ($r) => (float) ($r['summary']['due'] ?? 0)), 2);
  $overallDue = round((float) ($studentOverallDue ?? $totalRemaining), 2);
  $enr = $enrollment ?? $p->invoice?->enrollment;
  $st = $student ?? $enr?->student;
  $rcv = $receiver ?? $p->receiver;
  $tz = \App\Support\SchoolTime::timezone();
  $paidLocal = $p->paid_at ? $p->paid_at->copy()->setTimezone($tz) : null;
  $receiptNo = (string) ($p->batch_no ?? $p->receipt_no);
  $methodLabels = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'bank' => 'Bank'];
  $methodText = method_exists($p, 'methodLabel') ? $p->methodLabel() : ($methodLabels[strtolower((string) $p->method)] ?? strtoupper((string) $p->method));
  $receivedAccount = $p->received_account ?: ($p->method === 'cash' ? 'Cash Counter' : '-');
  $collector = \App\Support\ReceiptConfig::collectorDetails($rcv);
  $schoolName = \App\Models\Setting::get('school.name', 'School');
  $schoolAddress = trim((string) \App\Models\Setting::get('school.address', ''));
  $schoolPhone = trim((string) \App\Models\Setting::get('school.phone', ''));
  $guardianPhone = $st?->guardian_phone ?: $st?->father_mobile;
  $doAutoPrint = ! empty($autoprint) || request()->boolean('autoprint');

  // Admin-configurable A-to-Z visibility settings
  $showSchoolName = \App\Support\ReceiptConfig::isVisible('receipt.show_school_name');
  $showSchoolContact = \App\Support\ReceiptConfig::isVisible('receipt.show_school_contact');
  $showReceiptBadge = \App\Support\ReceiptConfig::isVisible('receipt.show_receipt_badge');
  $showReceiptNo = \App\Support\ReceiptConfig::isVisible('receipt.show_receipt_no');
  $showPaymentDatetime = \App\Support\ReceiptConfig::isVisible('receipt.show_payment_datetime');
  $showStudentName = \App\Support\ReceiptConfig::isVisible('receipt.show_student_name');
  $showStudentBn = \App\Support\ReceiptConfig::isVisible('receipt.show_student_bn');
  $showStudentUid = \App\Support\ReceiptConfig::isVisible('receipt.show_student_uid');
  $showAdmissionNo = \App\Support\ReceiptConfig::isVisible('receipt.show_admission_no');
  $showClassRoll = \App\Support\ReceiptConfig::isVisible('receipt.show_class_roll');
  $showAcademicYear = \App\Support\ReceiptConfig::isVisible('receipt.show_academic_year');
  $showParents = \App\Support\ReceiptConfig::isVisible('receipt.show_parents');
  $showGuardianMobile = \App\Support\ReceiptConfig::isVisible('receipt.show_guardian_mobile');
  $showFeeItems = \App\Support\ReceiptConfig::isVisible('receipt.show_fee_items');
  $showBillDue = \App\Support\ReceiptConfig::isVisible('receipt.show_bill_due');
  $showOverallDue = \App\Support\ReceiptConfig::isVisible('receipt.show_overall_due');
  $showPaidBadge = \App\Support\ReceiptConfig::isVisible('receipt.show_paid_badge');
  $showPaymentAccount = \App\Support\ReceiptConfig::isVisible('receipt.show_payment_account');
  $showPayerPhone = \App\Support\ReceiptConfig::isVisible('receipt.show_payer_phone');
  $showTransactionRef = \App\Support\ReceiptConfig::isVisible('receipt.show_transaction_ref');
  $showPaymentNote = \App\Support\ReceiptConfig::isVisible('receipt.show_payment_note');
  $showReceiverDetails = \App\Support\ReceiptConfig::isVisible('receipt.show_receiver_details');
  $showCollectorName = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_name');
  $showCollectorRole = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_role');
  $showCollectorEmpNo = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_employee_no');
  $showCollectorUid = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_uid');
  $showCollectorEmail = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_email');
  $showCollectorPhone = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_phone');
  $showCollectorEntryTime = \App\Support\ReceiptConfig::isVisible('receipt.show_collector_entry_time');
  $showBarcode = \App\Support\ReceiptConfig::isVisible('receipt.show_barcode');
  $showQr = \App\Support\ReceiptConfig::isVisible('receipt.show_qr');
  $showSignatures = \App\Support\ReceiptConfig::isVisible('receipt.show_signatures');
  $showFooterNote = \App\Support\ReceiptConfig::isVisible('receipt.show_footer_note');
  $footerNote = \App\Support\ReceiptConfig::footerNote();

  $vUrl = $verifyUrl ?? \App\Support\ReceiptConfig::verificationUrl($receiptNo, false);
  $pUrl = $pdfUrl ?? \App\Support\ReceiptConfig::verificationUrl($receiptNo, true);
  $qUrl = $qrTargetUrl ?? \App\Support\ReceiptConfig::qrTargetUrl($receiptNo);
  $qrMarkup = $qrSvg ?? \App\Support\QrSvg::render($qUrl, 108);

  // ---- Code 39 barcode (pure inline SVG, no network) ----
  $c39 = [
    '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn', '4' => 'nnnwwnnnw',
    '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw', '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn',
    'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn',
    'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
    'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww', 'O' => 'wnnnwnnwn',
    'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
    'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn',
    'Z' => 'nwwnwnnnn', '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '*' => 'nwnnwnwnn',
  ];
  $barcodeText = preg_replace('/[^0-9A-Z.\- ]/', '-', strtoupper($receiptNo)) ?: '0';
  $barRects = [];
  $bx = 0;
  foreach (str_split('*' . $barcodeText . '*') as $ch) {
      $pat = $c39[$ch] ?? $c39['-'];
      foreach (str_split($pat) as $i => $el) {
          $w = $el === 'w' ? 3 : 1;
          if ($i % 2 === 0) {
              $barRects[] = [$bx, $w];
          }
          $bx += $w;
      }
      $bx += 1;
  }
  $barWidth = max($bx - 1, 1);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Receipt {{ $receiptNo }} — {{ $schoolName }}</title>
<style>
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body {
    background: #e9ebef;
    color: #000;
    font-family: "Segoe UI", system-ui, -apple-system, "Noto Sans Bengali", "Kalpurush", Arial, sans-serif;
    font-size: 12px;
    line-height: 1.35;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .noprint.pos-toolbar {
    position: sticky; top: 0; z-index: 10;
    display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; align-items: center;
    padding: 10px 12px; background: #1d1d1f; color: #fff;
    box-shadow: 0 2px 10px rgba(0,0,0,.18);
  }
  .pos-toolbar button, .pos-toolbar a {
    font: 600 13px/1 system-ui, sans-serif; border: 0; border-radius: 8px;
    padding: 9px 14px; cursor: pointer; text-decoration: none; color: #fff; background: #3a3a3c;
  }
  .pos-toolbar .primary { background: #0a84ff; }
  .pos-toolbar .is-on { background: #30d158; color: #000; }
  .pos-toolbar .hint { font-size: 11px; opacity: .7; width: 100%; text-align: center; }

  .ticket {
    width: 302px;
    margin: 18px auto 30px;
    padding: 12px 10px 18px;
    background: #fff;
    box-shadow: 0 6px 24px rgba(0,0,0,.14);
    border-radius: 3px;
  }
  body.mode-a4 .ticket { width: 640px; padding: 22px 26px; font-size: 13px; }

  .c { text-align: center; }
  .school { font-size: 16px; font-weight: 800; letter-spacing: .2px; text-transform: uppercase; line-height: 1.2; }
  .school-sub { font-size: 11px; }
  .badge {
    display: inline-block; margin-top: 5px; padding: 2px 8px;
    border: 1.5px solid #000; font-weight: 800; font-size: 12px; letter-spacing: 1px;
  }
  .hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
  .sec-title { font-weight: 800; font-size: 11px; letter-spacing: .8px; text-transform: uppercase; margin: 2px 0 3px; }
  table.kv { width: 100%; border-collapse: collapse; }
  table.kv td { padding: 1px 0; vertical-align: top; }
  table.kv td.k { width: 38%; font-weight: 600; white-space: nowrap; padding-right: 4px; }
  table.kv td.v { word-break: break-word; }
  table.items { width: 100%; border-collapse: collapse; }
  table.items th { text-align: left; font-size: 11px; border-bottom: 1px solid #000; padding: 2px 0; }
  table.items td { padding: 3px 0; vertical-align: top; border-bottom: 1px dotted #000; }
  table.items .n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
  .small { font-size: 10.5px; }
  .total-box {
    border-top: 3px double #000; border-bottom: 3px double #000;
    padding: 5px 0; margin: 6px 0; display: flex; justify-content: space-between; align-items: baseline;
    font-size: 16px; font-weight: 900;
  }
  .row { display: flex; justify-content: space-between; gap: 6px; }
  .row .n { font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .paid-tag { display: inline-block; border: 1.5px solid #000; padding: 0 5px; font-weight: 900; font-size: 11px; }
  .barcode { margin: 8px auto 2px; text-align: center; }
  .barcode svg { width: 100%; max-width: 64mm; height: 38px; display: block; margin: 0 auto; }
  .barcode .bc-txt { font-family: "Consolas", "Courier New", monospace; font-size: 11px; letter-spacing: 1px; }
  .qr-box { margin: 8px auto 2px; text-align: center; }
  .qr-box svg { display: block; margin: 0 auto; }
  .qr-caption { font-size: 10px; font-weight: 700; margin-top: 3px; }
  .qr-url { font-size: 9px; word-break: break-all; margin-top: 1px; }
  .sigs { display: flex; justify-content: space-between; gap: 14px; margin-top: 24px; font-size: 10.5px; }
  .sigs div { flex: 1; text-align: center; border-top: 1px solid #000; padding-top: 2px; }
  .thanks { text-align: center; font-size: 11px; margin-top: 8px; font-weight: 600; }
  .feed { height: 6mm; }

  @media print {
    .noprint, .topbar, .app-footer, nav, header.topbar, footer, #mobileDrawer, .toast, [data-toast], .pos-toolbar { display: none !important; }
    @page { size: 80mm auto; margin: 2mm 3mm; }
    html, body, main, .app-shell {
      background: #fff !important; margin: 0 !important; padding: 0 !important; box-shadow: none !important;
    }
    body, body * { color: #000 !important; box-shadow: none !important; text-shadow: none !important; }
    body { font-size: 12px; }
    .ticket { width: 100% !important; max-width: 74mm; margin: 0 !important; padding: 0 !important; border-radius: 0; box-shadow: none !important; }
    body.mode-a4 .ticket { max-width: none; font-size: 13px; }
    .school { font-size: 16px; }
    .total-box { font-size: 16px; }
    .hr { border-top: 1px dashed #000 !important; }
    .feed { height: 6mm; }
  }
</style>
<style id="pageSizeStyle">@media print { @page { size: 80mm auto; margin: 2mm 3mm; } }</style>
</head>
<body>

<div class="noprint pos-toolbar">
  <button type="button" class="primary" onclick="window.print()">&#128424; Print 80mm POS Receipt</button>
  <button type="button" id="modePosBtn" class="is-on" onclick="setReceiptMode('pos')">80mm Thermal POS (XP-Q807K)</button>
  <button type="button" id="modeA4Btn" onclick="setReceiptMode('a4')">A4 Wide Copy</button>
  <a href="{{ $pUrl }}" target="_blank">&#128196; Download PDF</a>
  <a href="{{ $vUrl }}" target="_blank">Verify Page</a>
  @if ($st)
    <a href="{{ route('students.show', $st->uid) }}">&larr; Back to Student</a>
  @endif
  <div class="hint">Printer: Xprinter XP-Q807K · Paper 80mm (72mm printable) · QR verifies at {{ \App\Support\ReceiptConfig::domain() }}</div>
</div>

<div class="ticket" id="receiptTicket">
  {{-- 1. School header --}}
  @if ($showSchoolName || $showSchoolContact || $showReceiptBadge)
    <div class="c">
      @if ($showSchoolName)<div class="school">{{ $schoolName }}</div>@endif
      @if ($showSchoolContact)
        @if ($schoolAddress !== '')<div class="school-sub">{{ $schoolAddress }}</div>@endif
        @if ($schoolPhone !== '')<div class="school-sub">Phone: {{ $schoolPhone }}</div>@endif
      @endif
      @if ($showReceiptBadge)<div class="badge">GUARDIAN FEE RECEIPT</div>@endif
    </div>
    <hr class="hr">
  @endif

  {{-- 2. Receipt metadata --}}
  @if ($showReceiptNo || $showPaymentDatetime)
    <table class="kv">
      @if ($showReceiptNo)<tr><td class="k">Receipt No.</td><td class="v"><strong>{{ $receiptNo }}</strong></td></tr>@endif
      @if ($showPaymentDatetime)<tr><td class="k">Date &amp; Time</td><td class="v">{{ $paidLocal ? $paidLocal->format('d M Y') : '-' }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td></tr>@endif
    </table>
    <hr class="hr">
  @endif

  {{-- 3. Student & guardian --}}
  @if ($showStudentName || $showStudentBn || $showStudentUid || $showAdmissionNo || $showClassRoll || $showAcademicYear || $showParents || $showGuardianMobile)
    <div class="sec-title">Student &amp; Guardian</div>
    <table class="kv">
      @if ($showStudentName || ($showStudentBn && $st?->name_bn))
        <tr><td class="k">Student</td><td class="v">@if ($showStudentName)<strong>{{ $st?->name ?? '-' }}</strong>@endif @if ($showStudentBn && $st?->name_bn)@if ($showStudentName)<br>@endif{{ $st->name_bn }}@endif</td></tr>
      @endif
      @if ($showStudentUid)<tr><td class="k">Student ID</td><td class="v"><strong>{{ $st?->uid ?? '-' }}</strong></td></tr>@endif
      @if ($showAdmissionNo && $st?->admission_no)<tr><td class="k">Admission No.</td><td class="v">{{ $st->admission_no }}</td></tr>@endif
      @if ($showAcademicYear && $enr?->academicYear?->name)<tr><td class="k">Academic Year</td><td class="v">{{ $enr->academicYear->name }}</td></tr>@endif
      @if ($showClassRoll)
        <tr><td class="k">Class/Section</td><td class="v">{{ $enr?->section?->label() ?? '-' }}</td></tr>
        <tr><td class="k">Roll No.</td><td class="v"><strong>{{ $enr?->roll_no ?? '-' }}</strong></td></tr>
      @endif
      @if ($showAcademicYear && $enr?->studyGroup?->name)<tr><td class="k">Group</td><td class="v">{{ $enr->studyGroup->name }}</td></tr>@endif
      @if ($showAcademicYear && $enr?->shift)<tr><td class="k">Shift</td><td class="v">{{ $enr->shift }}</td></tr>@endif
      @if ($showParents)
        <tr><td class="k">Father</td><td class="v">{{ $st?->father_name ?: '-' }}</td></tr>
        <tr><td class="k">Mother</td><td class="v">{{ $st?->mother_name ?: '-' }}</td></tr>
      @endif
      @if ($showGuardianMobile)
        <tr><td class="k">Guardian Mobile</td><td class="v">{{ $guardianPhone ?: '-' }}</td></tr>
      @endif
    </table>
    <hr class="hr">
  @endif

  {{-- 4. Itemized fees --}}
  @if ($showFeeItems)
    <div class="sec-title">Fee Details</div>
    <table class="items">
      <thead><tr><th>Item</th><th class="n">Paid</th><th class="n">Due</th></tr></thead>
      <tbody>
      @foreach ($receiptItems as $item)
        @php($pay = $item['payment'])
        @php($sum = $item['summary'])
        <tr>
          <td>
            <strong>{{ $pay->invoice?->title }}</strong>
            <div class="small">{{ $pay->invoice?->typeLabel() }}@if ($receiptItems->count() > 1) · {{ $pay->receipt_no }}@endif</div>
            @if ((float) ($sum['late_fee'] ?? 0) > 0)<div class="small">+ Late fee ৳ {{ number_format($sum['late_fee'], 2) }}</div>@endif
            @if ((float) ($sum['waived'] ?? 0) > 0)<div class="small">− Waived ৳ {{ number_format($sum['waived'], 2) }}</div>@endif
          </td>
          <td class="n"><strong>৳ {{ number_format($pay->amount, 2) }}</strong></td>
          <td class="n">৳ {{ number_format($sum['due'] ?? 0, 2) }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  @endif

  {{-- 5. Totals --}}
  <div class="total-box"><span>TOTAL PAID NOW</span><span>৳ {{ number_format($grandTotal, 2) }}</span></div>
  @if ($showBillDue)
    <div class="row"><span>Remaining Balance (This Bill)</span><span class="n">৳ {{ number_format($totalRemaining, 2) }}</span></div>
  @endif
  @if ($showOverallDue)
    <div class="row"><span>Overall Student Due</span><span class="n">৳ {{ number_format($overallDue, 2) }}</span></div>
  @endif
  @if ($showPaidBadge && $overallDue <= 0.004)
    <div class="c" style="margin-top:4px"><span class="paid-tag">NO DUE / PAID IN FULL</span></div>
  @endif
  <hr class="hr">

  {{-- 6. Payment method & account --}}
  @if ($showPaymentAccount || ($showPayerPhone && ! empty($p->payer_phone)) || ($showTransactionRef && ! empty($p->transaction_ref)) || ($showPaymentNote && ! empty($p->note)))
    <div class="sec-title">Payment Method &amp; Account</div>
    <table class="kv">
      @if ($showPaymentAccount)
        <tr><td class="k">Method</td><td class="v"><strong>{{ $methodText }}</strong></td></tr>
        <tr><td class="k">Received Account</td><td class="v">{{ $receivedAccount }}</td></tr>
      @endif
      @if ($showPayerPhone && ! empty($p->payer_phone))<tr><td class="k">Sender / Payer No.</td><td class="v">{{ $p->payer_phone }}</td></tr>@endif
      @if ($showTransactionRef && ! empty($p->transaction_ref))<tr><td class="k">TrxID / Ref</td><td class="v"><strong>{{ $p->transaction_ref }}</strong></td></tr>@endif
      @if ($showPaymentNote && ! empty($p->note))<tr><td class="k">Note</td><td class="v">{{ $p->note }}</td></tr>@endif
    </table>
    <hr class="hr">
  @endif

  {{-- 7. Collected by (with individual staff field variations) --}}
  @if ($showReceiverDetails && ($showCollectorName || $showCollectorRole || $showCollectorEmpNo || $showCollectorUid || $showCollectorEmail || $showCollectorPhone || $showCollectorEntryTime))
    <div class="sec-title">Collected By</div>
    <table class="kv">
      @if ($showCollectorName)<tr><td class="k">Received By</td><td class="v"><strong>{{ $collector['name'] }}</strong></td></tr>@endif
      @if ($showCollectorRole)<tr><td class="k">Role</td><td class="v">{{ $collector['role'] }}</td></tr>@endif
      @if ($showCollectorEmpNo && $collector['employee_no'])<tr><td class="k">Employee No.</td><td class="v">{{ $collector['employee_no'] }}</td></tr>@endif
      @if ($showCollectorUid && $collector['uid'])<tr><td class="k">Staff ID</td><td class="v">{{ $collector['uid'] }}</td></tr>@endif
      @if ($showCollectorEmail && $collector['email'])<tr><td class="k">Email</td><td class="v">{{ $collector['email'] }}</td></tr>@endif
      @if ($showCollectorPhone && $collector['phone'])<tr><td class="k">Phone</td><td class="v">{{ $collector['phone'] }}</td></tr>@endif
      @if ($showCollectorEntryTime)<tr><td class="k">Entry Time</td><td class="v">{{ $paidLocal ? $paidLocal->format('Y-m-d') : '-' }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td></tr>@endif
    </table>
    <hr class="hr">
  @endif

  {{-- 8. Barcode --}}
  @if ($showBarcode)
    <div class="barcode">
      <svg viewBox="0 0 {{ $barWidth }} 40" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="Barcode {{ $barcodeText }}" xmlns="http://www.w3.org/2000/svg">
        <rect x="0" y="0" width="{{ $barWidth }}" height="40" fill="#fff"/>
        @foreach ($barRects as $bar)<rect x="{{ $bar[0] }}" y="0" width="{{ $bar[1] }}" height="40" fill="#000"/>@endforeach
      </svg>
      <div class="bc-txt">{{ $receiptNo }} · {{ $st?->uid }}</div>
    </div>
  @endif

  {{-- 9. Verification QR Code (Domain + Direct PDF) --}}
  @if ($showQr)
    <div class="qr-box">
      {!! $qrMarkup !!}
      <div class="qr-caption">Scan QR to Verify &amp; Download PDF</div>
      <div class="qr-url">{{ \App\Support\ReceiptConfig::domain() }}</div>
    </div>
  @endif

  @if ($showSignatures)
    <div class="sigs">
      <div>Guardian Signature</div>
      <div>Receiver Signature</div>
    </div>
  @endif
  @if ($showFooterNote)
    <div class="thanks">{{ $footerNote }}</div>
  @endif
  <div class="feed"></div>
</div>

<script>
  function setReceiptMode(mode) {
    var a4 = mode === 'a4';
    document.body.classList.toggle('mode-a4', a4);
    document.getElementById('modeA4Btn').classList.toggle('is-on', a4);
    document.getElementById('modePosBtn').classList.toggle('is-on', !a4);
    document.getElementById('pageSizeStyle').textContent = a4
      ? '@media print { @page { size: A4 portrait; margin: 12mm; } }'
      : '@media print { @page { size: 80mm auto; margin: 2mm 3mm; } }';
  }
  @if ($doAutoPrint)
  window.addEventListener('load', function () {
    setTimeout(function () { window.print(); }, 350);
  });
  @endif
</script>
</body>
</html>
