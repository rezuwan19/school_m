@extends('layout')
@section('title', 'Money Receipt ' . $receiptNo)
@section('content')
@php
  $tz = \App\Support\SchoolTime::timezone();
  $paidLocal = $p->paid_at ? $p->paid_at->copy()->setTimezone($tz) : null;
  $guardianPhone = $student?->guardian_phone ?: $student?->father_mobile;
@endphp

<div class="page-head">
  <div>
    <span class="eyebrow">Verified Money Receipt Scan</span>
    <h1>Receipt <span class="uid">{{ $receiptNo }}</span></h1>
    <p class="page-head-sub">Paid on {{ $paidLocal ? $paidLocal->format('d M Y') : '-' }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }} &middot; Total Paid: <strong>৳ {{ number_format($grandTotal, 2) }}</strong></p>
  </div>
  <div class="page-actions">
    <a class="btn" href="{{ $printUrl }}" target="_blank">Print 80mm / A4 Receipt</a>
    <a class="btn sec" href="{{ $pdfUrl }}" target="_blank">Download PDF</a>
    @if ($student)
      <a class="btn sec" href="{{ route('scan.show', $student->uid) }}">View Student Profile</a>
    @endif
    <a class="btn sec" href="{{ route('scan') }}">Scan Another &rarr;</a>
  </div>
</div>

<div class="row" style="gap:1rem;align-items:stretch">
  <div class="card" style="flex:1">
    <h2>Student &amp; Guardian</h2>
    <div class="table-wrap">
      <table>
        <tbody>
          <tr><th style="width:40%">Student Name</th><td><strong>{{ $student?->name ?? '-' }}</strong>@if ($student?->name_bn) <span class="mute">({{ $student->name_bn }})</span>@endif</td></tr>
          <tr><th>Student ID</th><td><span class="uid">{{ $student?->uid ?? '-' }}</span></td></tr>
          @if ($student?->admission_no)<tr><th>Admission No.</th><td class="num">{{ $student->admission_no }}</td></tr>@endif
          <tr><th>Class / Section</th><td>{{ $enrollment?->section?->label() ?? '-' }} &middot; Roll <strong class="num">{{ $enrollment?->roll_no ?? '-' }}</strong></td></tr>
          @if ($enrollment?->academicYear?->name)<tr><th>Academic Year</th><td>{{ $enrollment->academicYear->name }}@if ($enrollment->shift) ({{ $enrollment->shift }})@endif</td></tr>@endif
          <tr><th>Father / Mother</th><td>{{ $student?->father_name ?: '-' }} / {{ $student?->mother_name ?: '-' }}</td></tr>
          <tr><th>Guardian Mobile</th><td class="num">{{ $guardianPhone ?: '-' }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card" style="flex:1">
    <h2>Payment &amp; Collector Info</h2>
    <div class="table-wrap">
      <table>
        <tbody>
          <tr><th style="width:40%">Payment Method</th><td><strong>{{ $p->methodLabel() }}</strong></td></tr>
          <tr><th>Receiving Account</th><td>{{ $p->received_account ?: ($p->method === 'cash' ? 'Cash Counter' : '-') }}</td></tr>
          @if (! empty($p->payer_phone))<tr><th>Sender / Payer No.</th><td class="num">{{ $p->payer_phone }}</td></tr>@endif
          @if (! empty($p->transaction_ref))<tr><th>TrxID / Ref</th><td class="num"><strong>{{ $p->transaction_ref }}</strong></td></tr>@endif
          @if (! empty($p->note))<tr><th>Note</th><td>{{ $p->note }}</td></tr>@endif
          <tr><th>Collected By (Name)</th><td><strong>{{ $collector['name'] }}</strong></td></tr>
          <tr><th>Designation / Role</th><td>{{ $collector['role'] }}</td></tr>
          @if ($collector['employee_no'])<tr><th>Employee No.</th><td class="num">{{ $collector['employee_no'] }}</td></tr>@endif
          @if ($collector['uid'])<tr><th>Staff UID</th><td><span class="uid">{{ $collector['uid'] }}</span></td></tr>@endif
          @if ($collector['phone'])<tr><th>Collector Phone</th><td class="num">{{ $collector['phone'] }}</td></tr>@endif
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card" style="margin-top:1rem">
  <div class="card-header">
    <h2>Itemized Fee Breakdown</h2>
    @if ($studentOverallDue <= 0.004)
      <span class="tag ok">NO DUE / PAID IN FULL</span>
    @else
      <span class="tag warn num">Overall Due: ৳ {{ number_format($studentOverallDue, 2) }}</span>
    @endif
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Fee Item</th>
          <th>Type</th>
          <th style="text-align:right">Paid Now</th>
          <th style="text-align:right">Remaining Due</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($rows as $row)
          @php
            $pay = $row['payment'];
            $sum = $row['summary'];
          @endphp
          <tr>
            <td><strong>{{ $pay->invoice?->title ?? 'Fee' }}</strong></td>
            <td class="mute">{{ $pay->invoice?->typeLabel() }}</td>
            <td class="num" style="text-align:right"><strong>৳ {{ number_format($pay->amount, 2) }}</strong></td>
            <td class="num" style="text-align:right">৳ {{ number_format($sum['due'] ?? 0, 2) }}</td>
          </tr>
        @endforeach
        <tr>
          <th colspan="2">Total Paid Now</th>
          <th class="num" style="text-align:right;font-size:1rem">৳ {{ number_format($grandTotal, 2) }}</th>
          <th class="num" style="text-align:right">৳ {{ number_format($totalRemaining, 2) }}</th>
        </tr>
      </tbody>
    </table>
  </div>
</div>
@endsection
