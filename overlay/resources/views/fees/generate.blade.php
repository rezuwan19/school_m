@extends('layout')
@section('title', 'Generate invoices')
@section('content')
<div class="page-head">
  <div>
    <h1>Generate invoices</h1>
    <p class="page-head-sub">Create recurring School, Coaching, and Session invoices from the class fee structure.</p>
  </div>
</div>
@include('fees._nav')

@if (! $year)
  <div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
    <span class="mute">Create an academic year first.</span>
    @can('management.settings')
      <a class="btn sm" href="{{ route('settings.edit') }}#academic-years">+ Create Academic Year &rarr;</a>
    @endcan
  </div>
@else
<p class="mute" style="margin-bottom:1rem">
  Invoices are generated from the <a href="{{ route('fees.structure', ['year' => $year->id]) }}">fee structure</a> of <strong>{{ $year->name }}</strong>, one per active student, using their class amount. Running the same month again never creates duplicates. Use <strong>Preview</strong> first to check totals without creating anything.
</p>

@php($defaultMonth = today()->format('Y-m'))
<div class="card">
  <h2>Monthly School &amp; Coaching fees</h2>
  <form method="post" action="{{ route('fees.generate.run') }}" class="row">@csrf
    <input type="hidden" name="year_id" value="{{ $year->id }}">
    <div>
      <label>Fee option</label>
      <select name="type" style="width:100%">
        <option value="school_coaching" @selected(old('type') === 'school_coaching')>Both School + Coaching fee</option>
        <option value="monthly" @selected(old('type', 'school_coaching') === 'monthly')>School / Class fee only</option>
        <option value="coaching" @selected(old('type') === 'coaching')>Coaching fee only</option>
      </select>
    </div>
    <div><label>Month</label><input type="month" name="month" value="{{ old('month', $defaultMonth) }}" required style="width:100%"></div>
    <div><label>Due date</label><input type="date" name="due_date" value="{{ old('due_date', today()->format('Y-m') . '-' . str_pad((string) $dueDay, 2, '0', STR_PAD_LEFT)) }}" required style="width:100%"></div>
    <div><label>Class</label><select name="class_id" style="width:100%"><option value="">All classes</option>@foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    <div class="fit"><button name="preview" value="1" class="sec">Preview</button><button>Generate</button></div>
  </form>
  <p class="mute" style="margin-top:.7rem">Late fee applies only to the Monthly School fee after the due date (configured in Settings).</p>
</div>

<div class="card">
  <h2>Session fee</h2>
  <form method="post" action="{{ route('fees.generate.run') }}" class="row">@csrf
    <input type="hidden" name="type" value="session"><input type="hidden" name="year_id" value="{{ $year->id }}">
    <div><label>Due date</label><input type="date" name="due_date" required style="width:100%"></div>
    <div><label>Class</label><select name="class_id" style="width:100%"><option value="">All classes</option>@foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    <div class="fit"><button name="preview" value="1" class="sec">Preview</button><button>Generate</button></div>
  </form>
  <p class="mute" style="margin-top:.7rem">
    Admission fee is charged automatically when admitting a new student. Exam fees are set per class when creating an exam in <a href="{{ route('results.index') }}">Exam &amp; Results</a>, and custom fees can be added from <a href="{{ route('fees.index') }}">Fees Overview</a> or a student's profile.
  </p>
</div>
@endif
@endsection
