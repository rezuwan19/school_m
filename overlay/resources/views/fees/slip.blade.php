@extends('layout')
@section('title', 'Fee Slip - ' . $student->uid)
@section('content')
<a class="back-link noprint" href="{{ route('students.show', $student->uid) }}">&larr; Back to student</a>

<div class="card" style="max-width:620px;margin:0 auto">
  <div style="text-align:center;margin-bottom:1.1rem">
    <div class="eyebrow">Fee Bill / Due Slip</div>
    <h1 style="margin-top:.25rem">{{ \App\Models\Setting::get('school.name', 'School') }}</h1>
    <div class="mute num">Date: {{ today()->toDateString() }}</div>
  </div>

  <div class="table-wrap" style="margin-bottom:1rem">
    <table class="kv-table">
      <tr>
        <th>Student</th>
        <td><strong>{{ $student->name }}</strong></td>
        <th>ID</th>
        <td><span class="uid">{{ $student->uid }}</span></td>
      </tr>
      <tr>
        <th>Class / Roll</th>
        <td colspan="3">{{ $enrollment ? $enrollment->label() . ' (' . $enrollment->academicYear->name . ')' : '-' }}</td>
      </tr>
    </table>
  </div>

  <div class="table-wrap">
    <table>
      <thead><tr><th>Fee item</th><th>Type</th><th>Due date</th><th class="num">Due amount</th></tr></thead>
      <tbody>
      @forelse ($rows as $r)
        <tr>
          <td><strong>{{ $r['invoice']->title }}</strong></td>
          <td><span class="tag">{{ $r['invoice']->typeLabel() }}</span></td>
          <td class="num">{{ $r['invoice']->due_date->toDateString() }}</td>
          <td class="num"><strong>৳ {{ number_format($r['sum']['due'], 2) }}</strong></td>
        </tr>
      @empty
        <tr><td colspan="4" class="mute">No due items selected.</td></tr>
      @endforelse
      </tbody>
      <tfoot>
        <tr><th colspan="3">Total payable</th><th class="num"><strong>৳ {{ number_format($totalDue, 2) }}</strong></th></tr>
      </tfoot>
    </table>
  </div>

  <div class="noprint" style="text-align:center;margin-top:1rem">
    <button onclick="window.print()">Print slip</button>
  </div>
</div>
@endsection
