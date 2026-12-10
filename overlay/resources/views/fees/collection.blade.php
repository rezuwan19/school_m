@extends('layout')
@section('title', 'Collection report')
@section('content')
<div class="page-head">
  <div>
    <h1>Collection report</h1>
    <p class="page-head-sub">Cash, bKash, Nagad, Rocket &amp; bank receipts, waivers, and collector breakdowns for any date range.</p>
  </div>
</div>
@include('fees._nav')

<form method="get" action="{{ route('fees.collection') }}" class="card row">
  <div><label>From</label><input type="date" name="from" value="{{ $rep['from'] }}" style="width:100%"></div>
  <div><label>To</label><input type="date" name="to" value="{{ $rep['to'] }}" style="width:100%"></div>
  <div><label>Received by</label><select name="by" style="width:100%"><option value="">Everyone</option>@foreach ($collectors as $u)<option value="{{ $u->id }}" @selected((string) $by === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
  <div class="fit"><button>Show</button><button class="sec" name="format" value="csv">Download CSV</button><button class="sec" type="button" onclick="window.print()">Print</button></div>
</form>

<div class="grid">
  <div class="card stat-card"><div class="stat-label">Total collected</div><div class="stat">৳ {{ number_format($rep['total'], 2) }}</div></div>
  <div class="card stat-card"><div class="stat-label">Payments</div><div class="stat">{{ $rep['count'] }}</div></div>
  <div class="card stat-card"><div class="stat-label">Waived in this period</div><div class="stat">৳ {{ number_format($rep['waived_total'], 2) }}</div></div>
</div>

<div class="grid">
  <div class="card">
    <h2>By fee type</h2>
    <table><tbody>@forelse ($rep['by_type'] as $k => $v)<tr><td>{{ $k }}</td><td class="num"><strong>৳ {{ number_format($v, 2) }}</strong></td></tr>@empty<tr><td class="mute">-</td></tr>@endforelse</tbody></table>
  </div>
  <div class="card">
    <h2>By collector</h2>
    <table><tbody>@forelse ($rep['by_user'] as $k => $v)<tr><td>{{ $k }}</td><td class="num"><strong>৳ {{ number_format($v, 2) }}</strong></td></tr>@empty<tr><td class="mute">-</td></tr>@endforelse</tbody></table>
  </div>
  @if (count($rep['by_day']) > 1)
  <div class="card">
    <h2>By day</h2>
    <table><tbody>@foreach ($rep['by_day'] as $k => $v)<tr><td class="num">{{ $k }}</td><td class="num"><strong>৳ {{ number_format($v, 2) }}</strong></td></tr>@endforeach</tbody></table>
  </div>
  @endif
</div>

<div class="card">
  <div class="card-header">
    <h2>Payments &amp; Money Receipts</h2>
    <input type="search" id="receiptQuickFilter" placeholder="Quick filter by Receipt No, Student, UID, TrxID..." style="max-width:300px;width:100%" oninput="const q=this.value.toLowerCase();document.querySelectorAll('#collectionPaymentsTable tbody tr').forEach(tr=>{tr.style.display=tr.textContent.toLowerCase().includes(q)?'':'none';});">
  </div>
  <div class="table-wrap">
    <table id="collectionPaymentsTable">
      <thead><tr><th>Receipt</th><th>Date / time</th><th>Student</th><th>Invoice</th><th>Method</th><th>Account / TrxID</th><th>Received by</th><th class="num">Taka</th><th class="noprint"></th></tr></thead>
      <tbody>
      @forelse ($rep['payments'] as $p)
        <tr>
          <td><a class="uid" href="{{ route('fees.receipt', $p) }}">{{ $p->receipt_no }}</a>@if ($p->batch_no)<div class="mute num" style="font-size:.72rem">{{ $p->batch_no }}</div>@endif</td>
          <td class="num">{{ $p->paid_at->copy()->setTimezone(\App\Support\SchoolTime::timezone())->format('Y-m-d') }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td>
          <td><strong>{{ $p->invoice->enrollment->student->name }}</strong><br><span class="mute num">{{ $p->invoice->enrollment->student->uid }}</span></td>
          <td>{{ $p->invoice->title }}</td>
          <td><span class="tag">{{ method_exists($p, 'methodLabel') ? $p->methodLabel() : strtoupper((string) $p->method) }}</span></td>
          <td>{{ $p->received_account ?: '-' }}@if (! empty($p->transaction_ref))<div class="mute num" style="font-size:.76rem">TrxID: {{ $p->transaction_ref }}</div>@endif @if (! empty($p->payer_phone))<div class="mute num" style="font-size:.76rem">From: {{ $p->payer_phone }}</div>@endif</td>
          <td>{{ $p->receiver->name ?? '-' }}</td>
          <td class="num"><strong>{{ number_format($p->amount, 2) }}</strong></td>
          <td class="noprint"><a class="btn sm sec" href="{{ route('fees.receipt', ['payment' => $p->id, 'autoprint' => 1]) }}" target="_blank">Print 80mm</a></td>
        </tr>
      @empty
        <tr><td colspan="9" class="mute">No payments in this period.</td></tr>
      @endforelse
      </tbody>
      <tfoot>
        <tr><th colspan="7">Total</th><th class="num">{{ number_format($rep['total'], 2) }}</th><th class="noprint"></th></tr>
      </tfoot>
    </table>
  </div>
</div>
@endsection
