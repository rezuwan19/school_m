@extends('layout')
@section('title', 'Fees')
@section('content')
<div class="page-head">
  <div>
    <h1>Fees</h1>
    <p class="page-head-sub">Collect cash, bKash, Nagad, Rocket and bank payments, issue custom charges, and review today's receipts.</p>
  </div>
</div>
@include('fees._nav')

<div class="card">
  <h2>Collect a payment</h2>
  <p class="mute" style="margin-bottom:.8rem">Scan the student's ID card (or type the ID, e.g. S0000123). The student's page shows every open invoice with a "Take payment" box.</p>
  @can('scan.use')
  <form method="post" action="{{ route('scan.lookup') }}" class="row">@csrf
    <div style="flex:3"><label>Student ID</label><input name="uid" placeholder="S0000123" autofocus autocomplete="off" required style="width:100%"></div>
    <div class="fit"><button>Open student</button></div>
  </form>
  @endcan
</div>

<div class="card">
  <div class="card-header">
    <h2>Today's collection</h2>
    <span class="tag ok num">Total: ৳ {{ number_format($today->sum('amount'), 2) }}</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Receipt</th><th>Time</th><th>Student</th><th>Invoice</th><th>Method</th><th>Account / TrxID</th><th>Received by</th><th class="num">Taka</th><th></th></tr></thead>
      <tbody>
      @forelse ($today as $p)
        <tr>
          <td><a class="uid" href="{{ route('fees.receipt', $p) }}">{{ $p->batch_no ?? $p->receipt_no }}</a>@if ($p->batch_no)<div class="mute num" style="font-size:.72rem">{{ $p->receipt_no }}</div>@endif</td>
          <td class="num">{{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td>
          <td><strong>{{ $p->invoice->enrollment->student->name }}</strong></td>
          <td>{{ $p->invoice->title }}</td>
          <td><span class="tag">{{ method_exists($p, 'methodLabel') ? $p->methodLabel() : strtoupper((string) $p->method) }}</span></td>
          <td>{{ $p->received_account ?: '-' }}@if (! empty($p->transaction_ref))<div class="mute num" style="font-size:.76rem">TrxID: {{ $p->transaction_ref }}</div>@endif</td>
          <td>{{ $p->receiver?->name ?? '-' }}</td>
          <td class="num"><strong>{{ number_format($p->amount, 2) }}</strong></td>
          <td><a class="btn sm sec" href="{{ route('fees.receipt', ['payment' => $p->id, 'autoprint' => 1]) }}" target="_blank">Print 80mm</a></td>
        </tr>
      @empty
        <tr><td colspan="9" class="mute">Nothing collected today yet.</td></tr>
      @endforelse
      </tbody>
      <tfoot>
        <tr><th colspan="7">Total</th><th class="num">{{ number_format($today->sum('amount'), 2) }}</th><th></th></tr>
      </tfoot>
    </table>
  </div>
</div>

<div class="card">
  <h2>Custom invoice for a whole section ({{ $year?->name }})</h2>
  <p class="mute" style="margin-bottom:.8rem">For one-off charges (picnic, books, ...). Regular fees are made from <a href="{{ route('fees.generate') }}">Generate invoices</a>. Custom invoices never get a late fee.</p>
  <form method="post" action="{{ route('fees.bulk') }}" class="row">@csrf
    <div><label>Section</label><select name="section_id" style="width:100%">@foreach ($sections as $s)<option value="{{ $s->id }}">{{ $s->label() }}</option>@endforeach</select></div>
    <div><label>Description</label><input name="title" placeholder="Picnic 2027" required style="width:100%"></div>
    <div><label>Taka</label><input type="number" step="0.01" min="1" name="amount" required style="width:100%"></div>
    <div><label>Due date</label><input type="date" name="due_date" required style="width:100%"></div>
    <div class="fit"><button>Create</button></div>
  </form>
</div>
@endsection
