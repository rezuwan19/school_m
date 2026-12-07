@extends('layout')
@section('title', 'Admit Cards')
@section('content')
<div class="page-head">
  <div>
    <h1>Exam Admit Cards</h1>
    <p class="page-head-sub">Students with all dues cleared get instant admit cards; due students require Headmaster/Principal approval via Accountant.</p>
  </div>
  <div class="page-actions">
    @if ($canRequestOverride || $canReviewOverride)
      <a class="btn sec" href="{{ route('fees.approvals') }}">Approvals &amp; Override Requests</a>
    @endif
  </div>
</div>

@if ($exams->isEmpty())
  <div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
    <span class="mute">No exams found for the current academic year.</span>
    <div style="display:flex;gap:.45rem;flex-wrap:wrap">
      @can('management.settings')
        <a class="btn sec sm" href="{{ route('settings.edit') }}#academic-years">Academic Years</a>
      @endcan
      @can('results.marks')
        <a class="btn sm" href="{{ route('results.index') }}">+ Create Exam &rarr;</a>
      @endcan
    </div>
  </div>
@else
  <form method="get" class="card row">
    <div>
      <label>Select Exam</label>
      <select name="exam_id" style="width:100%">
        @foreach ($exams as $ex)
          <option value="{{ $ex->id }}" @selected($selectedExam && $selectedExam->id === $ex->id)>{{ $ex->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="fit"><button>Show</button></div>
  </form>

  <div class="card">
    <div class="card-header">
      <h2>{{ $selectedExam?->name }} — Admit Card Eligibility</h2>
      <span class="mute">{{ count($rows) }} student(s)</span>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Roll</th>
            <th>UID</th>
            <th>Student</th>
            <th>Class / Section</th>
            <th>Total Due</th>
            <th>Status</th>
            <th>Admit Card</th>
          </tr>
        </thead>
        <tbody>
        @forelse ($rows as $row)
          @php($elig = $row['eligibility'])
          @php($st = $row['student'])
          <tr>
            <td class="num">{{ $row['enrollment']->roll_no }}</td>
            <td><span class="uid">{{ $st->uid }}</span></td>
            <td><strong>{{ $st->name }}</strong></td>
            <td>{{ $row['enrollment']->section->label() }}</td>
            <td class="num">৳{{ number_format($elig['total_due'], 2) }}</td>
            <td>
              @if ($elig['reason'] === 'cleared')
                <span class="tag ok">Dues Cleared</span>
              @elseif ($elig['reason'] === 'override_approved')
                <span class="tag ok">Approved by Head/Principal</span>
              @elseif ($elig['override'] && $elig['override']->status === 'pending')
                <span class="tag warn">Override Pending</span>
              @elseif ($elig['override'] && $elig['override']->status === 'rejected')
                <span class="tag bad">Override Rejected</span>
              @else
                <span class="tag bad">Locked (Unpaid Dues)</span>
              @endif
            </td>
            <td>
              @if ($elig['eligible'])
                <a class="btn sm" href="{{ route('admit_cards.show', [$st->uid, $selectedExam->id]) }}" target="_blank">View / Print Admit Card</a>
              @elseif ($canRequestOverride && (! $elig['override'] || $elig['override']->status === 'rejected'))
                <form method="post" action="{{ route('fees.approvals.admit_override.request') }}" style="display:flex;gap:.35rem;align-items:center">
                  @csrf
                  <input type="hidden" name="student_id" value="{{ $st->id }}">
                  <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                  <input name="request_reason" required placeholder="Reason for Principal/Head" style="padding:.3rem .45rem;font-size:.8rem;min-width:160px">
                  <button type="submit" class="sec sm">Request Override</button>
                </form>
              @else
                <span class="mute" style="font-size:.8rem">Blocked until dues cleared</span>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="7" class="mute">No eligible students found for this exam.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endif
@endsection
