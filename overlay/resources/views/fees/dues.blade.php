@extends('layout')
@section('title', 'Dues')
@section('content')
<div class="page-head">
  <div>
    <h1>Dues</h1>
    <p class="page-head-sub">Outstanding balances by class, fee type, and overdue status.</p>
  </div>
</div>
@include('fees._nav')

<form method="get" action="{{ route('fees.dues') }}" class="card row">
  <div><label>Academic year</label><select name="year" style="width:100%">@foreach ($years as $y)<option value="{{ $y->id }}" @selected($year && $y->id === $year->id)>{{ $y->name }}</option>@endforeach</select></div>
  <div><label>Class</label><select name="class_id" style="width:100%"><option value="">All</option>@foreach ($classes as $c)<option value="{{ $c->id }}" @selected((string) $f['class_id'] === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
  <div><label>Fee type</label><select name="type" style="width:100%"><option value="">All</option>@foreach (\App\Services\Fees\FeeType::labels() as $k => $l)<option value="{{ $k }}" @selected($f['type'] === $k)>{{ $l }}</option>@endforeach</select></div>
  <div style="display:flex;flex-direction:column;gap:.2rem">
    <label class="check-label"><input type="checkbox" name="overdue" value="1" @checked($f['overdue'])> Overdue only</label>
    <label class="check-label"><input type="checkbox" name="left" value="1" @checked($f['left'])> Include students who left</label>
  </div>
  <div class="fit"><button>Show</button><button class="sec" name="format" value="csv">Download CSV</button></div>
</form>

<div class="grid">
  <div class="card stat-card"><div class="stat-label">Students with dues</div><div class="stat">{{ $rep['students'] }}</div></div>
  <div class="card stat-card"><div class="stat-label">Total due (as of {{ $rep['as_of'] }})</div><div class="stat">৳ {{ number_format($rep['total_due'], 2) }}</div></div>
  <div class="card stat-card"><div class="stat-label">Of which overdue</div><div class="stat" style="color:var(--bad)">৳ {{ number_format($rep['overdue_due'], 2) }}</div></div>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead><tr><th>Student</th><th>Class / Roll</th><th>Invoice</th><th>Due date</th><th class="num">Late fee</th><th class="num">Balance</th></tr></thead>
      <tbody>
      @forelse ($rep['rows'] as $row)
        @foreach ($row['invoices'] as $i => $inv)
        <tr>
          @if ($i === 0)
            <td rowspan="{{ count($row['invoices']) }}"><a href="{{ route('students.show', $row['student']->uid) }}"><strong>{{ $row['student']->name }}</strong></a><br><span class="mute num">{{ $row['student']->uid }} &middot; {{ $row['student']->guardian_phone }}</span></td>
            <td rowspan="{{ count($row['invoices']) }}">{{ $row['class'] }} - {{ $row['section'] }} / <span class="num">{{ $row['roll'] }}</span><br><strong class="num">Total ৳ {{ number_format($row['total_due'], 2) }}</strong></td>
          @endif
          <td>{{ $inv['invoice']->title }}</td>
          <td class="num">{{ $inv['invoice']->due_date->toDateString() }} @if ($inv['sum']['overdue'])<span class="tag bad">overdue</span>@endif</td>
          <td class="num">{{ $inv['sum']['late_fee'] > 0 ? number_format($inv['sum']['late_fee'], 2) : '-' }}</td>
          <td class="num"><strong>{{ number_format($inv['sum']['due'], 2) }}</strong></td>
        </tr>
        @endforeach
      @empty
        <tr><td colspan="6" class="mute">No dues for this selection.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
