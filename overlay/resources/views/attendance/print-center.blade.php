@extends('layout')
@section('title', 'Attendance PDF Print Center')
@section('content')
@php
  $weekStartVal = $currentWeekStart ?? now()->startOfWeek(\Illuminate\Support\Carbon::SATURDAY)->toDateString();
  $yearVal = (int) ($currentYear ?? now()->year);
  $yearOptions = range($yearVal + 1, max(2022, $yearVal - 4));
@endphp

<div class="page-head">
  <div>
    <h1>Attendance PDF Print Center</h1>
    <p class="page-head-sub">Print or download official A4 Landscape attendance registers — Daily, Weekly, Monthly (1–31), and Yearly — for Teachers and Students (দৈনিক, সাপ্তাহিক, মাসিক ও বার্ষিক অ্যাটেন্ডেন্স পিডিএফ প্রিন্ট)।</p>
  </div>
  <div class="page-actions">
    <a class="btn sec" href="{{ route('attendance.report') }}">Daily Report</a>
    @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
      <a class="btn sec" href="{{ route('attendance.teachers.monthly') }}">Monthly Teachers</a>
      <a class="btn sec" href="{{ route('attendance.visual') }}">Visual Attendance</a>
    @endif
  </div>
</div>

<div class="grid grid-2" style="gap:1rem">
  {{-- 1. Teachers & Staff A4 Landscape Attendance Print --}}
  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Teachers &amp; Staff</span>
        <h2>Teacher &amp; Staff Attendance Print</h2>
        <p class="mute" style="font-size:.82rem;margin-top:.15rem">টিচার ও স্টাফদের দৈনিক, সাপ্তাহিক, মাসিক (১–৩১ ম্যাট্রিক্স) ও বার্ষিক A4 Landscape প্রিন্ট করুন।</p>
      </div>
      <span class="tag ok">A4 Landscape</span>
    </div>

    <form method="get" action="{{ route('attendance.print.sheet') }}" target="_blank" class="inset-panel att-print-form" data-group="teacher" style="display:grid;gap:.75rem">
      <input type="hidden" name="type" value="teacher">

      <div>
        <label style="display:block;margin-bottom:.35rem">Report Period (সময়কাল)</label>
        <div class="period-tabs" style="display:grid;grid-template-columns:repeat(4,1fr);gap:.35rem">
          <label class="period-pill">
            <input type="radio" name="period" value="daily">
            <span>Daily</span>
          </label>
          <label class="period-pill">
            <input type="radio" name="period" value="weekly">
            <span>Weekly</span>
          </label>
          <label class="period-pill active">
            <input type="radio" name="period" value="monthly" checked>
            <span>Monthly</span>
          </label>
          <label class="period-pill">
            <input type="radio" name="period" value="yearly">
            <span>Yearly</span>
          </label>
        </div>
      </div>

      <div class="row" style="align-items:end">
        <div style="flex:1" data-field-for="daily" hidden>
          <label for="t-date">Select Date (তারিখ)</label>
          <input id="t-date" type="date" name="date" value="{{ $today }}" style="width:100%">
        </div>

        <div style="flex:1" data-field-for="weekly" hidden>
          <label for="t-week">Week Starting Saturday (সপ্তাহ শুরু — শনিবার)</label>
          <input id="t-week" type="date" name="week_start" value="{{ $weekStartVal }}" style="width:100%">
        </div>

        <div style="flex:1" data-field-for="monthly">
          <label for="t-month">Select Month (মাস)</label>
          <input id="t-month" type="month" name="month" value="{{ $currentMonth }}" style="width:100%">
        </div>

        <div style="flex:1" data-field-for="yearly" hidden>
          <label for="t-year">Select Year (বছর)</label>
          <select id="t-year" name="year" style="width:100%">
            @foreach ($yearOptions as $yr)
              <option value="{{ $yr }}" @selected($yr === $yearVal)>{{ $yr }} (Jan – Dec)</option>
            @endforeach
          </select>
        </div>

        <div style="flex:1">
          <label for="t-person">Staff Scope (সকল অথবা নির্দিষ্ট টিচার)</label>
          <select id="t-person" name="teacher_uid" style="width:100%">
            <option value="">All Teachers &amp; Staff</option>
            @foreach ($teachers as $t)
              <option value="{{ $t->uid }}">{{ $t->uid }} — {{ $t->user->name ?? 'Teacher' }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="row" style="align-items:end" data-field-for="monthly">
        <div style="flex:1">
          <label for="t-month-layout">Monthly Matrix Layout (মাসিক লেআউট)</label>
          <select id="t-month-layout" name="month_layout" style="width:100%">
            <option value="full" selected>Full 1–31 (1 Page Compact Matrix)</option>
            <option value="split">Split 1–15 &amp; 16–31 (Larger In/Out Times)</option>
          </select>
        </div>
      </div>

      <div style="display:flex;flex-wrap:wrap;gap:.85rem;align-items:center">
        <label class="check-label" style="font-size:.86rem">
          <input type="hidden" name="show_times" value="0">
          <input type="checkbox" name="show_times" value="1" checked>
          <span>Show In/Out Times (12h AM/PM)</span>
        </label>
      </div>

      <div style="display:flex;gap:.5rem;flex-wrap:wrap;padding-top:.15rem">
        <button type="submit">Open A4 Landscape Print</button>
        <button type="submit" formaction="{{ route('attendance.print.pdf') }}" name="download" value="1" class="sec">Download PDF</button>
      </div>
    </form>

    <div style="margin-top:.75rem;display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
      <span class="mute" style="font-size:.78rem;margin-right:.2rem">Quick Open:</span>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'daily', 'date' => $today, 'show_times' => 1]) }}">Today Daily</a>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'weekly', 'week_start' => $weekStartVal, 'show_times' => 1]) }}">This Week</a>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'monthly', 'month' => $currentMonth, 'month_layout' => 'full', 'show_times' => 1]) }}">This Month (1–31)</a>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'yearly', 'year' => $yearVal]) }}">Yearly {{ $yearVal }}</a>
    </div>
  </div>

  {{-- 2. Students A4 Landscape Attendance Print --}}
  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Students</span>
        <h2>Student Attendance Print</h2>
        <p class="mute" style="font-size:.82rem;margin-top:.15rem">স্টুডেন্টদের ক্লাস/সেকশনভিত্তিক দৈনিক, সাপ্তাহিক, মাসিক (১–৩১) ও বার্ষিক A4 Landscape প্রিন্ট করুন।</p>
      </div>
      <span class="tag ok">A4 Landscape</span>
    </div>

    <form method="get" action="{{ route('attendance.print.sheet') }}" target="_blank" class="inset-panel att-print-form" data-group="student" style="display:grid;gap:.75rem">
      <input type="hidden" name="type" value="student">

      <div>
        <label style="display:block;margin-bottom:.35rem">Report Period (সময়কাল)</label>
        <div class="period-tabs" style="display:grid;grid-template-columns:repeat(4,1fr);gap:.35rem">
          <label class="period-pill">
            <input type="radio" name="period" value="daily">
            <span>Daily</span>
          </label>
          <label class="period-pill">
            <input type="radio" name="period" value="weekly">
            <span>Weekly</span>
          </label>
          <label class="period-pill active">
            <input type="radio" name="period" value="monthly" checked>
            <span>Monthly</span>
          </label>
          <label class="period-pill">
            <input type="radio" name="period" value="yearly">
            <span>Yearly</span>
          </label>
        </div>
      </div>

      <div class="row" style="align-items:end">
        <div style="flex:1" data-field-for="daily" hidden>
          <label for="s-date">Select Date (তারিখ)</label>
          <input id="s-date" type="date" name="date" value="{{ $today }}" style="width:100%">
        </div>

        <div style="flex:1" data-field-for="weekly" hidden>
          <label for="s-week">Week Starting Saturday (সপ্তাহ শুরু — শনিবার)</label>
          <input id="s-week" type="date" name="week_start" value="{{ $weekStartVal }}" style="width:100%">
        </div>

        <div style="flex:1" data-field-for="monthly">
          <label for="s-month">Select Month (মাস)</label>
          <input id="s-month" type="month" name="month" value="{{ $currentMonth }}" style="width:100%">
        </div>

        <div style="flex:1" data-field-for="yearly" hidden>
          <label for="s-year">Select Year (বছর)</label>
          <select id="s-year" name="year" style="width:100%">
            @foreach ($yearOptions as $yr)
              <option value="{{ $yr }}" @selected($yr === $yearVal)>{{ $yr }} (Jan – Dec)</option>
            @endforeach
          </select>
        </div>

        <div style="flex:1">
          <label for="s-section">Class / Section (ক্লাস ও সেকশন)</label>
          <select id="s-section" name="section_id" style="width:100%">
            <option value="">All Classes &amp; Sections</option>
            @foreach ($sections as $s)
              <option value="{{ $s->id }}">{{ $s->label() }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="row" style="align-items:end" data-field-for="monthly">
        <div style="flex:1">
          <label for="s-month-layout">Monthly Matrix Layout (মাসিক লেআউট)</label>
          <select id="s-month-layout" name="month_layout" style="width:100%">
            <option value="full" selected>Full 1–31 (1 Page Compact Matrix)</option>
            <option value="split">Split 1–15 &amp; 16–31 (Larger In/Out Times)</option>
          </select>
        </div>
      </div>

      <div style="display:flex;flex-wrap:wrap;gap:.85rem;align-items:center">
        <label class="check-label" style="font-size:.86rem">
          <input type="hidden" name="show_times" value="0">
          <input type="checkbox" name="show_times" value="1" checked>
          <span>Show In/Out Times (12h AM/PM)</span>
        </label>
      </div>

      <div style="display:flex;gap:.5rem;flex-wrap:wrap;padding-top:.15rem">
        <button type="submit">Open A4 Landscape Print</button>
        <button type="submit" formaction="{{ route('attendance.print.pdf') }}" name="download" value="1" class="sec">Download PDF</button>
      </div>
    </form>

    <div style="margin-top:.75rem;display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
      <span class="mute" style="font-size:.78rem;margin-right:.2rem">Quick Open:</span>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'student', 'period' => 'daily', 'date' => $today, 'show_times' => 1]) }}">Today Daily</a>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'student', 'period' => 'weekly', 'week_start' => $weekStartVal, 'show_times' => 1]) }}">This Week</a>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'student', 'period' => 'monthly', 'month' => $currentMonth, 'month_layout' => 'full', 'show_times' => 1]) }}">This Month (1–31)</a>
      <a class="btn sec sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'student', 'period' => 'yearly', 'year' => $yearVal]) }}">Yearly {{ $yearVal }}</a>
    </div>
  </div>
</div>

@if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
<div class="card" style="margin-top:1rem">
  <div class="card-header">
    <div>
      <span class="eyebrow">Access Control Note</span>
      <h2>Who can print Attendance PDFs?</h2>
    </div>
    @can('staff.manage')
      <a class="btn sec sm" href="{{ route('access.index') }}">Role Permissions</a>
    @endcan
  </div>
  <p class="mute" style="font-size:.86rem">
    By default, <strong>Super Admin</strong>, <strong>Principal</strong>, and <strong>Headmaster</strong> can print and download Daily, Weekly, Monthly, and Yearly Attendance PDFs.
    <strong>Computer Operator</strong> does <em>not</em> have access by default — to grant access to a Computer Operator, open their profile in
    <a href="{{ route('teachers.index') }}">Staff</a> and check <strong>"Attendance PDF Print Access"</strong> (or enable <code>attendance.print</code> in Access Control).
  </p>
</div>
@endif

<style>
  .period-pill {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: .42rem .5rem;
    border-radius: 7px;
    border: 1px solid var(--line, #cbd5e1);
    background: var(--surface, #fff);
    font-size: .84rem;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
    transition: background .15s ease, border-color .15s ease, color .15s ease;
  }
  .period-pill input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
  }
  .period-pill.active {
    background: var(--pri, #1d4ed8);
    border-color: var(--pri, #1d4ed8);
    color: #fff;
  }
</style>

<script>
  (function () {
    document.querySelectorAll('.att-print-form').forEach(function (form) {
      function syncPeriod() {
        var checked = form.querySelector('input[name="period"]:checked');
        var val = checked ? checked.value : 'monthly';
        form.querySelectorAll('.period-pill').forEach(function (pill) {
          var radio = pill.querySelector('input[name="period"]');
          pill.classList.toggle('active', radio && radio.value === val);
        });
        form.querySelectorAll('[data-field-for]').forEach(function (box) {
          box.hidden = box.getAttribute('data-field-for') !== val;
        });
      }
      form.querySelectorAll('input[name="period"]').forEach(function (radio) {
        radio.addEventListener('change', syncPeriod);
      });
      syncPeriod();
    });
  })();
</script>
@endsection
