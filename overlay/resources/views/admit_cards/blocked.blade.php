@extends('layout')
@section('title', 'Admit Card Locked')
@section('content')
<div class="card" style="max-width:640px;margin:1.5rem auto">
  <span class="eyebrow">Admit Card Blocked</span>
  <h2 style="margin-top:.2rem">{{ $student->name }} ({{ $student->uid }}) — {{ $exam->name }}</h2>
  <p style="margin-top:.6rem">
    Admit card cannot be viewed or printed because the student has unpaid dues of
    <strong class="num">৳{{ number_format($eligibility['total_due'], 2) }}</strong>.
  </p>

  @if (! empty($eligibility['unpaid_invoices']))
    <ul style="margin:.6rem 0 1rem 1.2rem">
      @foreach ($eligibility['unpaid_invoices'] as $inv)
        <li>{{ $inv['title'] }} — <strong class="num">৳{{ number_format($inv['due'], 2) }}</strong></li>
      @endforeach
    </ul>
  @endif

  @if ($eligibility['override'])
    <div class="inset-panel" style="margin-bottom:1rem">
      Override Request Status: <strong>{{ ucfirst($eligibility['override']->status) }}</strong>
      @if ($eligibility['override']->review_remarks)
        <div class="mute">{{ $eligibility['override']->review_remarks }}</div>
      @endif
    </div>
  @endif

  @if ($canRequestOverride && (! $eligibility['override'] || $eligibility['override']->status === 'rejected'))
    <form method="post" action="{{ route('fees.approvals.admit_override.request') }}" class="inset-panel">
      @csrf
      <input type="hidden" name="student_id" value="{{ $student->id }}">
      <input type="hidden" name="exam_id" value="{{ $exam->id }}">
      <label>Request Headmaster / Principal Override</label>
      <input name="request_reason" required placeholder="Reason (e.g. Guardian promised payment)" style="width:100%;margin-bottom:.6rem">
      <button type="submit">Send Override Request</button>
    </form>
  @endif

  <div style="margin-top:1rem">
    <a class="btn sec" href="{{ route('admit_cards.index', ['exam_id' => $exam->id]) }}">&larr; Back to Admit Cards</a>
  </div>
</div>
@endsection
