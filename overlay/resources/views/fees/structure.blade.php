@extends('layout')
@section('title', 'Fee structure')
@section('content')
<div class="page-head">
  <div>
    <h1>Fee structure</h1>
    <p class="page-head-sub">Configure per-class School fee, Coaching fee, Session fee, and Admission fee.</p>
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
<div class="card">
  <div class="row">
    <form method="get" action="{{ route('fees.structure') }}" class="row" style="flex:1">
      <div><label>Academic year</label><select name="year" onchange="this.form.submit()" style="width:100%">@foreach ($years as $y)<option value="{{ $y->id }}" @selected($y->id === $year->id)>{{ $y->name }}</option>@endforeach</select></div>
      <noscript><div class="fit"><button>Show</button></div></noscript>
    </form>
    @if ($years->count() > 1)
    <form method="post" action="{{ route('fees.structure.copy') }}" class="row" style="flex:2">@csrf
      <input type="hidden" name="year_id" value="{{ $year->id }}">
      <div><label>Copy amounts from another year into {{ $year->name }} (existing amounts stay)</label>
        <select name="from_year_id" style="width:100%">@foreach ($years as $y)@if ($y->id !== $year->id)<option value="{{ $y->id }}">{{ $y->name }}</option>@endif @endforeach</select></div>
      <div class="fit"><button class="sec">Copy</button></div>
    </form>
    @endif
  </div>
</div>

<form method="post" action="{{ route('fees.structure.save') }}" class="card">@csrf
  <input type="hidden" name="year_id" value="{{ $year->id }}">
  <h2>Amounts per class for {{ $year->name }} (taka)</h2>
  <p class="mute" style="margin-bottom:.85rem">
    Every class has <strong>School / Class fee</strong>, <strong>Coaching fee</strong>, and <strong>Session fee</strong> (plus Admission fee).
    Exam fees are set directly when creating an exam in <a href="{{ route('results.index') }}">Exam &amp; Results</a> for the target class(es).
    Leave a box empty (or 0) if not applicable.
  </p>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Class</th>
          @foreach ($types as $t)
            <th>{{ $structureLabels[$t] ?? \App\Services\Fees\FeeType::label($t) }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
      @foreach ($classes as $c)
        <tr>
          <td><strong>{{ $c->name }}</strong></td>
          @foreach ($types as $t)
          <td><input type="number" step="0.01" min="0" class="num" style="width:8.5rem" name="amounts[{{ $c->id }}][{{ $t }}]" value="{{ isset($map[$c->id][$t]) ? rtrim(rtrim(number_format($map[$c->id][$t], 2, '.', ''), '0'), '.') : '' }}"></td>
          @endforeach
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
  <div style="margin-top:1.1rem"><button>Save fee structure</button></div>
</form>
@endif
@endsection
