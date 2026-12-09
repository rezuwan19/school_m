@php
  $schoolName = \App\Models\Setting::get('school.name', 'School');
  $schoolAddress = trim((string) \App\Models\Setting::get('school.address', ''));
  $schoolPhone = trim((string) \App\Models\Setting::get('school.phone', ''));
  $tz = \App\Support\SchoolTime::timezone();
  $paidLocal = $p->paid_at ? $p->paid_at->copy()->setTimezone($tz) : null;
  $rcvRole = $receiver?->teacher?->designation
      ?: ($receiver && method_exists($receiver, 'getRoleNames') && $receiver->getRoleNames()->isNotEmpty()
          ? ucwords(str_replace('_', ' ', $receiver->getRoleNames()->implode(', ')))
          : 'Accountant');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Verified Receipt {{ $receiptNo }} — {{ $schoolName }}</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #f5f5f7; color: #1d1d1f; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", system-ui, "Noto Sans Bengali", sans-serif; line-height: 1.45; }
  .wrap { max-width: 680px; margin: 22px auto; padding: 0 14px; }
  .card { background: #fff; border: 1px solid rgba(0,0,0,.1); border-radius: 16px; padding: 20px; box-shadow: 0 6px 22px rgba(0,0,0,.05); margin-bottom: 14px; }
  .verified-banner { background: rgba(31,136,61,.1); border: 1px solid rgba(31,136,61,.3); color: #1f883d; border-radius: 12px; padding: 12px 16px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px; }
  .actions { display: flex; flex-wrap: wrap; gap: 8px; }
  .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 15px; border-radius: 999px; font-weight: 600; font-size: 13px; text-decoration: none; cursor: pointer; border: 0; background: #0071e3; color: #fff; }
  .btn.sec { background: #e8e8ed; color: #1d1d1f; }
  h1 { margin: 4px 0 2px; font-size: 20px; }
  h2 { margin: 0 0 10px; font-size: 15px; border-bottom: 1px solid #e5e7eb; padding-bottom: 5px; }
  table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
  th, td { padding: 7px 6px; border-bottom: 1px solid #f0f0f3; text-align: left; }
  th { color: #6e6e73; font-weight: 600; width: 38%; }
  .num { text-align: right; font-variant-numeric: tabular-nums; }
  .total { font-size: 18px; font-weight: 800; color: #1f883d; }
  @media print { .noprint { display: none !important; } body { background: #fff; } .card { box-shadow: none; border: 1px solid #ccc; } }
</style>
</head>
<body>
<div class="wrap">
  <div class="verified-banner">
    <div>
      <strong>&#9989; Verified Official Money Receipt</strong>
      <div style="font-size:12px">Authenticity confirmed for Receipt <strong>{{ $receiptNo }}</strong></div>
    </div>
    <div class="actions noprint">
      <a class="btn" href="{{ $pdfUrl }}">Download PDF Receipt</a>
      <button type="button" class="btn sec" onclick="window.print()">Print</button>
    </div>
  </div>

  <div class="card" style="text-align:center">
    <div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6e6e73">Official Guardian Fee Receipt</div>
    <h1>{{ $schoolName }}</h1>
    @if (\App\Support\ReceiptConfig::isVisible('receipt.show_school_contact') && ($schoolAddress !== '' || $schoolPhone !== ''))
      <div style="font-size:13px;color:#6e6e73">{{ $schoolAddress }}@if ($schoolAddress && $schoolPhone) &middot; @endif{{ $schoolPhone ? 'Phone: ' . $schoolPhone : '' }}</div>
    @endif
  </div>

  <div class="card">
    <h2>Student &amp; Receipt Details</h2>
    <table>
      <tr><th>Receipt No.</th><td><strong>{{ $receiptNo }}</strong></td></tr>
      <tr><th>Date &amp; Time</th><td>{{ $paidLocal ? $paidLocal->format('d M Y') : '-' }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td></tr>
      <tr><th>Student Name</th><td><strong>{{ $student?->name ?? '-' }}</strong>@if (\App\Support\ReceiptConfig::isVisible('receipt.show_student_bn') && $student?->name_bn) ({{ $student->name_bn }})@endif</td></tr>
      <tr><th>Student ID</th><td>{{ $student?->uid ?? '-' }}</td></tr>
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_admission_no') && $student?->admission_no)
        <tr><th>Admission No.</th><td>{{ $student->admission_no }}</td></tr>
      @endif
      <tr><th>Class / Section</th><td>{{ $enrollment?->section?->label() ?? '-' }} &middot; <strong>Roll {{ $enrollment?->roll_no ?? '-' }}</strong></td></tr>
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_academic_year') && $enrollment?->academicYear?->name)
        <tr><th>Academic Year</th><td>{{ $enrollment->academicYear->name }}@if ($enrollment->shift) ({{ $enrollment->shift }} Shift)@endif</td></tr>
      @endif
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_parents'))
        <tr><th>Father / Mother</th><td>{{ $student?->father_name ?: '-' }} / {{ $student?->mother_name ?: '-' }}</td></tr>
      @endif
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_guardian_mobile'))
        <tr><th>Guardian Mobile</th><td>{{ $student?->guardian_phone ?: ($student?->father_mobile ?: '-') }}</td></tr>
      @endif
    </table>
  </div>

  <div class="card">
    <h2>Paid Fee Breakdown</h2>
    <table>
      <thead><tr><th>Fee Item</th><th class="num">Paid</th><th class="num">Due Left</th></tr></thead>
      <tbody>
      @foreach ($rows as $row)
        @php($pay = $row['payment'])
        @php($sum = $row['summary'])
        <tr>
          <td><strong>{{ $pay->invoice?->title }}</strong> <span style="font-size:12px;color:#6e6e73">({{ $pay->invoice?->typeLabel() }})</span></td>
          <td class="num"><strong>৳ {{ number_format($pay->amount, 2) }}</strong></td>
          <td class="num">৳ {{ number_format($sum['due'] ?? 0, 2) }}</td>
        </tr>
      @endforeach
      <tr>
        <th>Total Paid Now</th>
        <td class="num total" colspan="2">৳ {{ number_format($grandTotal, 2) }}</td>
      </tr>
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_overall_due'))
        <tr>
          <th>Overall Student Due</th>
          <td class="num" colspan="2"><strong>৳ {{ number_format($studentOverallDue, 2) }}</strong></td>
        </tr>
      @endif
      </tbody>
    </table>
  </div>

  @if (\App\Support\ReceiptConfig::isVisible('receipt.show_payment_account') || \App\Support\ReceiptConfig::isVisible('receipt.show_receiver_details'))
  <div class="card">
    <h2>Payment &amp; Collector Verification</h2>
    <table>
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_payment_account'))
        <tr><th>Payment Method</th><td><strong>{{ $p->methodLabel() }}</strong></td></tr>
        <tr><th>Received Account</th><td>{{ $p->received_account ?: ($p->method === 'cash' ? 'Cash Counter' : '-') }}</td></tr>
        @if (! empty($p->payer_phone))<tr><th>Sender Mobile</th><td>{{ $p->payer_phone }}</td></tr>@endif
        @if (! empty($p->transaction_ref))<tr><th>TrxID / Ref</th><td><strong>{{ $p->transaction_ref }}</strong></td></tr>@endif
      @endif
      @if (\App\Support\ReceiptConfig::isVisible('receipt.show_receiver_details'))
        @php($col = \App\Support\ReceiptConfig::collectorDetails($receiver))
        @if (\App\Support\ReceiptConfig::isVisible('receipt.show_collector_name'))
          <tr><th>Received By</th><td><strong>{{ $col['name'] }}</strong></td></tr>
        @endif
        @if (\App\Support\ReceiptConfig::isVisible('receipt.show_collector_role'))
          <tr><th>Designation / Role</th><td>{{ $col['role'] }}</td></tr>
        @endif
        @if (\App\Support\ReceiptConfig::isVisible('receipt.show_collector_employee_no') && $col['employee_no'])
          <tr><th>Employee No.</th><td>{{ $col['employee_no'] }}</td></tr>
        @endif
        @if (\App\Support\ReceiptConfig::isVisible('receipt.show_collector_uid') && $col['uid'])
          <tr><th>Staff ID</th><td>{{ $col['uid'] }}</td></tr>
        @endif
        @if (\App\Support\ReceiptConfig::isVisible('receipt.show_collector_phone') && $col['phone'])
          <tr><th>Collector Phone</th><td>{{ $col['phone'] }}</td></tr>
        @endif
      @endif
    </table>
  </div>
  @endif

  <div style="text-align:center;font-size:12px;color:#6e6e73;padding-bottom:18px">
    {{ \App\Support\ReceiptConfig::footerNote() }}
  </div>
</div>
</body>
</html>
