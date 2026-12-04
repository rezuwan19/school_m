@extends('layout')
@section('title', 'Receipt ' . ($p->batch_no ?? $p->receipt_no))
@section('content')
<a class="back-link noprint" href="{{ route('students.show', $p->invoice->enrollment->student->uid) }}">&larr; Back to student</a>

@php($receiptItems = $rows ?? collect([['payment' => $p, 'summary' => $summary]]))
@php($totalReceived = $grandTotal ?? (float) $p->amount)
@php($totalRemaining = round($receiptItems->sum(fn ($r) => $r['summary']['due']), 2))

<div class="card" style="max-width:620px;margin:0 auto">
  <div style="text-align:center;margin-bottom:1.15rem">
    <div class="eyebrow">Payment receipt</div>
    <h1 style="margin-top:.25rem">{{ \App\Models\Setting::get('school.name', 'School') }}</h1>
  </div>

  <div class="table-wrap" style="margin-bottom:1rem">
    <table class="kv-table">
      <tr>
        <th>Receipt no.</th>
        <td><span class="uid">{{ $p->batch_no ?? $p->receipt_no }}</span></td>
        <th>Date</th>
        <td class="num">{{ $p->paid_at->format('Y-m-d H:i') }}</td>
      </tr>
      <tr>
        <th>Student</th>
        <td><strong>{{ $p->invoice->enrollment->student->name }}</strong> <span class="mute num">({{ $p->invoice->enrollment->student->uid }})</span></td>
        <th>Class</th>
        <td>{{ $p->invoice->enrollment->label() }}</td>
      </tr>
      <tr>
        <th>Method</th>
        <td><span class="tag">{{ $p->method }}</span></td>
        <th>Received by</th>
        <td>{{ $p->receiver->name ?? '-' }}</td>
      </tr>
    </table>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Fee item</th>
          <th>Type</th>
          <th class="num">Amount received</th>
          <th class="num">Balance left</th>
        </tr>
      </thead>
      <tbody>
      @foreach ($receiptItems as $item)
        @php($pay = $item['payment'])
        @php($sum = $item['summary'])
        <tr>
          <td>
            <strong>{{ $pay->invoice->title }}</strong>
            @if ($receiptItems->count() > 1)
              <div class="mute num" style="font-size:.76rem">Line ref: {{ $pay->receipt_no }}</div>
            @endif
          </td>
          <td><span class="tag">{{ $pay->invoice->typeLabel() }}</span></td>
          <td class="num"><strong>৳ {{ number_format($pay->amount, 2) }}</strong></td>
          <td class="num">৳ {{ number_format($sum['due'], 2) }}</td>
        </tr>
      @endforeach
      </tbody>
      <tfoot>
        <tr>
          <th colspan="2">Total received ({{ $receiptItems->count() }} item{{ $receiptItems->count() > 1 ? 's' : '' }})</th>
          <th class="num"><strong>৳ {{ number_format($totalReceived, 2) }}</strong></th>
          <th class="num">৳ {{ number_format($totalRemaining, 2) }}</th>
        </tr>
      </tfoot>
    </table>
  </div>

  @if ($p->note)
    <p class="mute" style="margin-top:.75rem">Note: {{ $p->note }}</p>
  @endif
  <p class="mute" style="text-align:center;margin-top:1rem">Thank you.</p>
  <div class="noprint" style="text-align:center;margin-top:1rem">
    <button onclick="window.print()">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      Print receipt
    </button>
  </div>
</div>
@endsection
