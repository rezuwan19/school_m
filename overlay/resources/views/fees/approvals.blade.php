@extends('layout')
@section('title', 'Fee & Admit Card Approvals')
@section('content')
<div class="page-head">
  <div>
    <h1>Fee &amp; Admit Card Approvals</h1>
    <p class="page-head-sub">Old student opening due verification (Accountant &rarr; Head Sir) and due-student Admit Card override requests.</p>
  </div>
  <div class="page-actions">
    <a class="btn sec" href="{{ route('fees.index') }}">Fees</a>
    <a class="btn sec" href="{{ route('admit_cards.index') }}">Admit Cards</a>
  </div>
</div>

{{-- SECTION 1: OLD STUDENT OPENING DUE APPROVALS --}}
<div class="card">
  <div class="card-header">
    <div>
      <span class="eyebrow">Old Student Dues</span>
      <h2>Opening / Previous Due Requests</h2>
      <p class="mute" style="margin-top:.15rem">Submitted on admission &rarr; Accountant verifies &rarr; Head Sir approves or requests changes.</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Student</th>
          <th>Class / Months</th>
          <th>Submitted Amount</th>
          <th>Accountant Verified</th>
          <th>Status &amp; Remarks</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
      @forelse ($openingRequests as $req)
        <tr>
          <td>
            <a href="{{ route('students.show', $req->student->uid) }}"><strong>{{ $req->student->name }}</strong></a>
            <div class="mute" style="font-size:.78rem"><span class="uid">{{ $req->student->uid }}</span></div>
          </td>
          <td>
            {{ $req->enrollment?->section?->label() ?? '-' }}
            <div class="mute" style="font-size:.78rem">{{ $req->due_months }} month(s)</div>
          </td>
          <td class="num">৳{{ number_format((float) $req->estimated_amount, 2) }}</td>
          <td class="num">
            @if ($req->accountant_verified_amount !== null)
              <strong>৳{{ number_format((float) $req->accountant_verified_amount, 2) }}</strong>
              @if ($req->accountant_note)<div class="mute" style="font-size:.76rem">{{ $req->accountant_note }}</div>@endif
            @else
              <span class="mute">Pending</span>
            @endif
          </td>
          <td>
            @php
              $tagClass = match ($req->status) {
                'approved' => 'ok',
                'changes_requested' => 'bad',
                default => 'warn',
              };
            @endphp
            <span class="tag {{ $tagClass }}">{{ \App\Models\OpeningDueRequest::STATUSES[$req->status] ?? $req->status }}</span>
            @if ($req->head_remarks)
              <div class="mute" style="font-size:.76rem;margin-top:.2rem">Head Sir: {{ $req->head_remarks }}</div>
            @endif
          </td>
          <td style="min-width:250px">
            @if ($isAccountant && in_array($req->status, ['pending_accountant', 'changes_requested'], true))
              <form method="post" action="{{ route('fees.approvals.opening_due.accountant', $req->id) }}" style="display:flex;flex-direction:column;gap:.35rem">
                @csrf
                <div style="display:flex;gap:.35rem">
                  <input type="number" step="0.01" min="0.01" name="accountant_verified_amount" value="{{ $req->accountant_verified_amount ?? $req->estimated_amount }}" required placeholder="Verified ৳" style="flex:1;padding:.3rem .45rem;font-size:.82rem">
                  <input type="number" min="0" max="60" name="due_months" value="{{ $req->due_months }}" placeholder="Mo" style="width:64px;padding:.3rem .45rem;font-size:.82rem">
                </div>
                <input name="accountant_note" value="{{ $req->accountant_note }}" placeholder="Accountant note" style="padding:.3rem .45rem;font-size:.82rem">
                <button type="submit" class="sec sm">Verify &amp; Submit to Head Sir</button>
              </form>
            @elseif ($isHead && $req->status === 'pending_head')
              <form method="post" action="{{ route('fees.approvals.opening_due.head', $req->id) }}" style="display:flex;flex-direction:column;gap:.35rem">
                @csrf
                <input name="head_remarks" placeholder="Remarks / changes needed" style="padding:.3rem .45rem;font-size:.82rem">
                <div style="display:flex;gap:.35rem">
                  <button type="submit" name="decision" value="approve" class="sm">Approve &amp; Invoice</button>
                  <button type="submit" name="decision" value="request_changes" class="bad sm">Request Changes</button>
                </div>
              </form>
            @else
              <span class="mute" style="font-size:.8rem">
                {{ $req->status === 'approved' ? 'Invoiced' : 'Waiting for next step' }}
              </span>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="mute">No opening due requests found.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

{{-- SECTION 2: ADMIT CARD OVERRIDE REQUESTS --}}
<div class="card">
  <div class="card-header">
    <div>
      <span class="eyebrow">Exam Admit Cards</span>
      <h2>Admit Card Override Requests (Due Students)</h2>
      <p class="mute" style="margin-top:.15rem">Accountant requests permission for a student with dues &rarr; Headmaster / Principal approves.</p>
    </div>
  </div>

  @if ($isAccountant && $exams->isNotEmpty() && $students->isNotEmpty())
  <form method="post" action="{{ route('fees.approvals.admit_override.request') }}" class="inset-panel" style="margin-bottom:1rem">
    @csrf
    <div style="font-weight:600;margin-bottom:.45rem">Send New Admit Card Override Request</div>
    <div class="row">
      <div style="flex:1.4">
        <label>Student</label>
        <select name="student_id" required style="width:100%">
          @foreach ($students as $st)
            <option value="{{ $st->id }}">{{ $st->name }} ({{ $st->uid }})</option>
          @endforeach
        </select>
      </div>
      <div style="flex:1">
        <label>Exam</label>
        <select name="exam_id" required style="width:100%">
          @foreach ($exams as $ex)
            <option value="{{ $ex->id }}">{{ $ex->name }}</option>
          @endforeach
        </select>
      </div>
      <div style="flex:1.6">
        <label>Reason / Guardian Commitment</label>
        <input name="request_reason" required placeholder="e.g. Guardian spoke to Principal; will pay next week" style="width:100%">
      </div>
      <div class="fit">
        <button type="submit">Send Request</button>
      </div>
    </div>
  </form>
  @endif

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Student</th>
          <th>Exam</th>
          <th>Due Snapshot</th>
          <th>Reason</th>
          <th>Status</th>
          <th>Review</th>
        </tr>
      </thead>
      <tbody>
      @forelse ($admitOverrides as $ov)
        <tr>
          <td>
            <a href="{{ route('students.show', $ov->student->uid) }}"><strong>{{ $ov->student->name }}</strong></a>
            <div class="mute" style="font-size:.78rem"><span class="uid">{{ $ov->student->uid }}</span></div>
          </td>
          <td>{{ $ov->exam->name }}</td>
          <td class="num">৳{{ number_format((float) $ov->due_snapshot, 2) }}</td>
          <td>{{ $ov->request_reason }}</td>
          <td>
            <span class="tag {{ $ov->status === 'approved' ? 'ok' : ($ov->status === 'rejected' ? 'bad' : 'warn') }}">{{ ucfirst($ov->status) }}</span>
            @if ($ov->review_remarks)
              <div class="mute" style="font-size:.76rem;margin-top:.2rem">{{ $ov->review_remarks }}</div>
            @endif
          </td>
          <td style="min-width:230px">
            @if ($isHead && $ov->status === 'pending')
              <form method="post" action="{{ route('fees.approvals.admit_override.review', $ov->id) }}" style="display:flex;flex-direction:column;gap:.35rem">
                @csrf
                <input name="review_remarks" placeholder="Approval / rejection note" style="padding:.3rem .45rem;font-size:.82rem">
                <div style="display:flex;gap:.35rem">
                  <button type="submit" name="decision" value="approved" class="sm">Accept (Allow Admit Card)</button>
                  <button type="submit" name="decision" value="rejected" class="bad sm">Reject</button>
                </div>
              </form>
            @elseif ($ov->status === 'approved')
              <a class="btn sec sm" href="{{ route('admit_cards.show', [$ov->student->uid, $ov->exam_id]) }}" target="_blank">Open Admit Card</a>
            @else
              <span class="mute" style="font-size:.8rem">{{ $ov->reviewer?->name ?? '-' }}</span>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="mute">No admit card override requests yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
