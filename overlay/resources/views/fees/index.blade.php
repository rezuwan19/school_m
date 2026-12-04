@extends('layout')
@section('title', 'Fees')
@section('content')
<div class="page-head">
  <div>
    <h1>Fees</h1>
    <p class="page-head-sub">Collect cash payments, issue custom charges, and review today's receipts.</p>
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
      <thead><tr><th>Receipt</th><th>Student</th><th>Invoice</th><th class="num">Taka</th></tr></thead>
      <tbody>
      @forelse ($today as $p)
        <tr>
          <td><a class="uid" href="{{ route('fees.receipt', $p) }}">{{ $p->receipt_no }}</a></td>
          <td><strong>{{ $p->invoice->enrollment->student->name }}</strong></td>
          <td>{{ $p->invoice->title }}</td>
          <td class="num"><strong>{{ number_format($p->amount, 2) }}</strong></td>
        </tr>
      @empty
        <tr><td colspan="4" class="mute">Nothing collected today yet.</td></tr>
      @endforelse
      </tbody>
      <tfoot>
        <tr><th colspan="3">Total</th><th class="num">{{ number_format($today->sum('amount'), 2) }}</th></tr>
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
