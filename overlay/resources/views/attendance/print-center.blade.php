@extends('layout')
@section('title', 'Attendance PDF Print Center')
@section('content')
<div class="page-head">
  <div>
    <h1>Attendance PDF Print Center</h1>
    <p class="page-head-sub">Print or download official Daily &amp; Monthly attendance PDFs for Teachers and Students (প্রতিদিনের ও প্রতি মাসের অ্যাটেন্ডেন্স পিডিএফ প্রিন্ট)।</p>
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
  {{-- 1. Teacher & Staff Attendance PDF --}}
  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Teachers &amp; Staff</span>
        <h2>Teacher Attendance PDF</h2>
        <p class="mute" style="font-size:.82rem;margin-top:.15rem">টিচার ও স্টাফদের প্রতিদিনের অথবা প্রতি মাসের অ্যাটেন্ডেন্স পিডিএফ প্রিন্ট করুন।</p>
      </div>
      <span class="tag ok">A4 PDF</span>
    </div>

    <div class="inset-panel" style="margin-bottom:.85rem">
      <strong>Daily Teacher Attendance (প্রতিদিনের রিপোর্ট)</strong>
      <form method="get" action="{{ route('attendance.print.pdf') }}" target="_blank" class="row" style="margin-top:.55rem;align-items:end">
        <input type="hidden" name="type" value="teacher">
        <input type="hidden" name="period" value="daily">
        <div style="flex:1">
          <label for="t-daily-date">Select Date (তারিখ)</label>
          <input id="t-daily-date" type="date" name="date" value="{{ $today }}" required style="width:100%">
        </div>
        <div class="fit" style="display:flex;gap:.35rem">
          <button type="submit">Print / View PDF</button>
          <button type="submit" name="download" value="1" class="sec">Download</button>
        </div>
      </form>
    </div>

    <div class="inset-panel">
      <strong>Monthly Teacher Attendance (প্রতি মাসের রিপোর্ট)</strong>
      <form method="get" action="{{ route('attendance.print.pdf') }}" target="_blank" style="margin-top:.55rem;display:grid;gap:.65rem">
        <input type="hidden" name="type" value="teacher">
        <input type="hidden" name="period" value="monthly">
        <div class="row" style="align-items:end">
          <div style="flex:1">
            <label for="t-monthly-month">Select Month (মাস)</label>
            <input id="t-monthly-month" type="month" name="month" value="{{ $currentMonth }}" required style="width:100%">
          </div>
          <div style="flex:1">
            <label for="t-monthly-person">Staff Scope (সকল অথবা নির্দিষ্ট টিচার)</label>
            <select id="t-monthly-person" name="teacher_uid" style="width:100%">
              <option value="">All Teachers &amp; Staff (Summary)</option>
              @foreach ($teachers as $t)
                <option value="{{ $t->uid }}">{{ $t->uid }} — {{ $t->user->name ?? 'Teacher' }} (Date-by-Date)</option>
              @endforeach
            </select>
          </div>
        </div>
        <div style="display:flex;gap:.45rem;flex-wrap:wrap">
          <button type="submit">Print / View Monthly PDF</button>
          <button type="submit" name="download" value="1" class="sec">Download PDF</button>
        </div>
      </form>
    </div>
  </div>

  {{-- 2. Student Attendance PDF --}}
  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Students</span>
        <h2>Student Attendance PDF</h2>
        <p class="mute" style="font-size:.82rem;margin-top:.15rem">স্টুডেন্টদের প্রতিদিনের অথবা প্রতি মাসের ক্লাস/সেকশনভিত্তিক পিডিএফ প্রিন্ট করুন।</p>
      </div>
      <span class="tag ok">A4 PDF</span>
    </div>

    <div class="inset-panel" style="margin-bottom:.85rem">
      <strong>Daily Student Attendance (প্রতিদিনের রিপোর্ট)</strong>
      <form method="get" action="{{ route('attendance.print.pdf') }}" target="_blank" style="margin-top:.55rem;display:grid;gap:.65rem">
        <input type="hidden" name="type" value="student">
        <input type="hidden" name="period" value="daily">
        <div class="row" style="align-items:end">
          <div style="flex:1">
            <label for="s-daily-date">Select Date (তারিখ)</label>
            <input id="s-daily-date" type="date" name="date" value="{{ $today }}" required style="width:100%">
          </div>
          <div style="flex:1">
            <label for="s-daily-sec">Class / Section (ক্লাস ও সেকশন)</label>
            <select id="s-daily-sec" name="section_id" style="width:100%">
              <option value="">All Classes &amp; Sections</option>
              @foreach ($sections as $s)
                <option value="{{ $s->id }}">{{ $s->label() }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div style="display:flex;gap:.45rem;flex-wrap:wrap">
          <button type="submit">Print / View Daily PDF</button>
          <button type="submit" name="download" value="1" class="sec">Download PDF</button>
        </div>
      </form>
    </div>

    <div class="inset-panel">
      <strong>Monthly Student Attendance (প্রতি মাসের রিপোর্ট)</strong>
      <form method="get" action="{{ route('attendance.print.pdf') }}" target="_blank" style="margin-top:.55rem;display:grid;gap:.65rem">
        <input type="hidden" name="type" value="student">
        <input type="hidden" name="period" value="monthly">
        <div class="row" style="align-items:end">
          <div style="flex:1">
            <label for="s-monthly-month">Select Month (মাস)</label>
            <input id="s-monthly-month" type="month" name="month" value="{{ $currentMonth }}" required style="width:100%">
          </div>
          <div style="flex:1">
            <label for="s-monthly-sec">Class / Section (ক্লাস ও সেকশন)</label>
            <select id="s-monthly-sec" name="section_id" style="width:100%">
              <option value="">All Classes &amp; Sections</option>
              @foreach ($sections as $s)
                <option value="{{ $s->id }}">{{ $s->label() }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div style="display:flex;gap:.45rem;flex-wrap:wrap">
          <button type="submit">Print / View Monthly PDF</button>
          <button type="submit" name="download" value="1" class="sec">Download PDF</button>
        </div>
      </form>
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
    By default, <strong>Super Admin</strong>, <strong>Principal</strong>, and <strong>Headmaster</strong> can print and download Daily &amp; Monthly Attendance PDFs.
    <strong>Computer Operator</strong> does <em>not</em> have access by default — to grant access to a Computer Operator, open their profile in
    <a href="{{ route('teachers.index') }}">Staff</a> and check <strong>"Allow printing Daily &amp; Monthly Attendance PDFs"</strong> (or enable <code>attendance.print</code> in Access Control).
  </p>
</div>
@endif
@endsection
