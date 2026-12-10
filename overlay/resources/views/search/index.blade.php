@extends('layout')
@section('title', 'Universal Search')
@section('content')
<div class="page-head">
  <div>
    <h1>Universal Search</h1>
    <p class="page-head-sub">Search Teachers, Staff, Students, and Money Receipts (Bills) by name, UID, employee/admission number, phone, receipt number, or TrxID.</p>
  </div>
</div>

<form method="get" action="{{ route('search.index') }}" class="card" style="margin-bottom:1rem">
  <div class="row" style="align-items:end">
    <div style="flex:2.5">
      <label for="univ-q">Search Query</label>
      <input id="univ-q" name="q" value="{{ $q }}" placeholder="Type Name, UID (S.../T...), Receipt No (B...), Employee/Admission No., or Phone..." autofocus style="width:100%">
    </div>
    <div>
      <label for="univ-scope">Search In</label>
      <select id="univ-scope" name="scope" style="width:100%">
        <option value="all" @selected($scope === 'all')>All (Teachers, Students &amp; Receipts)</option>
        @if ($canSearchTeachers)
          <option value="teachers" @selected($scope === 'teachers')>Teachers &amp; Staff Only</option>
        @endif
        @if ($canSearchStudents)
          <option value="students" @selected($scope === 'students')>Students Only</option>
        @endif
        @if ($canSearchReceipts)
          <option value="receipts" @selected($scope === 'receipts')>Money Receipts (Bills)</option>
        @endif
      </select>
    </div>
    <div class="fit">
      <button type="submit">Search</button>
    </div>
  </div>
</form>

@if ($q === '' && $scope !== 'receipts')
  <div class="card inset-panel">
    <p class="mute" style="margin:0">Enter a name, ID, phone number, or Money Receipt number above to search across Teachers, Students, and Bills.</p>
  </div>
@else
  @if ($canSearchTeachers && in_array($scope, ['all', 'teachers'], true) && $q !== '')
    <div class="card" style="margin-bottom:1rem">
      <div class="card-header">
        <h2>Teachers &amp; Staff</h2>
        <span class="tag num">{{ $teachers->count() }} result(s)</span>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Designation / Role</th>
              <th>Employee No.</th>
              <th>Phone</th>
              <th style="text-align:right">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($teachers as $t)
              <tr>
                <td><span class="uid">{{ $t->uid }}</span></td>
                <td><strong>{{ $t->user->name ?? '-' }}</strong><div class="mute" style="font-size:.78rem">{{ $t->user->email ?? '' }}</div></td>
                <td><span class="tag">{{ $t->designation ?: ucwords(str_replace('_', ' ', $t->primaryRoleName())) }}</span></td>
                <td class="num">{{ $t->employee_no ?? '-' }}</td>
                <td class="num">{{ $t->phone ?? '-' }}</td>
                <td style="text-align:right">
                  @can('teachers.manage')
                    <a class="btn sec sm" href="{{ route('teachers.show', $t->uid) }}">Profile</a>
                  @endcan
                  @can('scan.use')
                    <a class="btn sec sm" href="{{ route('scan.show', $t->uid) }}">Scan View</a>
                  @endcan
                </td>
              </tr>
            @empty
              <tr><td colspan="6" class="mute">No teachers or staff matched "{{ $q }}".</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @endif

  @if ($canSearchStudents && in_array($scope, ['all', 'students'], true) && $q !== '')
    <div class="card" style="margin-bottom:1rem">
      <div class="card-header">
        <h2>Students</h2>
        <span class="tag num">{{ $students->count() }} result(s)</span>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>Student Name</th>
              <th>Class / Roll</th>
              <th>Admission No.</th>
              <th>Guardian Mobile</th>
              <th style="text-align:right">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($students as $s)
              @php
                $curEnr = $s->currentEnrollment();
              @endphp
              <tr>
                <td><span class="uid">{{ $s->uid }}</span></td>
                <td>
                  <strong>{{ $s->name }}</strong>
                  @if ($s->name_bn)<div class="mute" style="font-size:.78rem">{{ $s->name_bn }}</div>@endif
                </td>
                <td>{{ $curEnr?->section?->label() ?? '-' }}@if ($curEnr?->roll_no) &middot; Roll <strong class="num">{{ $curEnr->roll_no }}</strong>@endif</td>
                <td class="num">{{ $s->admission_no ?? '-' }}</td>
                <td class="num">{{ $s->guardian_phone ?: ($s->father_mobile ?: '-') }}</td>
                <td style="text-align:right">
                  <a class="btn sec sm" href="{{ route('students.show', $s->uid) }}">Profile</a>
                  @can('scan.use')
                    <a class="btn sec sm" href="{{ route('scan.show', $s->uid) }}">Scan View</a>
                  @endcan
                </td>
              </tr>
            @empty
              <tr><td colspan="6" class="mute">No students matched "{{ $q }}".</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @endif

  @if ($canSearchReceipts && in_array($scope, ['all', 'receipts'], true))
    <div class="card">
      <div class="card-header">
        <h2>Money Receipts (Bills)</h2>
        <span class="tag num">{{ $receipts->count() }} receipt(s)</span>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Receipt No.</th>
              <th>Date &amp; Time</th>
              <th>Student</th>
              <th>Fee / Invoice</th>
              <th>Collected By</th>
              <th class="num">Amount</th>
              <th style="text-align:right">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($receipts as $p)
              @php
                $rNo = (string) ($p->batch_no ?? $p->receipt_no);
                $st = $p->invoice?->enrollment?->student;
              @endphp
              <tr>
                <td>
                  <a class="uid" href="{{ route('fees.receipt', $p->id) }}">{{ $rNo }}</a>
                  @if ($p->transaction_ref)<div class="mute num" style="font-size:.74rem">TrxID: {{ $p->transaction_ref }}</div>@endif
                </td>
                <td class="num" style="font-size:.82rem">{{ $p->paid_at ? $p->paid_at->copy()->setTimezone(\App\Support\SchoolTime::timezone())->format('Y-m-d') : '-' }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td>
                <td>
                  <strong>{{ $st?->name ?? '-' }}</strong>
                  @if ($st?->uid)<div class="mute num" style="font-size:.76rem">{{ $st->uid }}</div>@endif
                </td>
                <td>{{ $p->invoice?->title ?? '-' }}</td>
                <td>{{ $p->receiver?->name ?? '-' }}</td>
                <td class="num"><strong>৳ {{ number_format((float) $p->amount, 2) }}</strong></td>
                <td style="text-align:right">
                  <div style="display:flex;gap:.3rem;justify-content:flex-end;flex-wrap:wrap">
                    <a class="btn sec sm" href="{{ route('fees.receipt', $p->id) }}" target="_blank">Print 80mm</a>
                    <a class="btn sec sm" href="{{ \App\Support\ReceiptConfig::verificationUrl($rNo, true) }}" target="_blank">PDF</a>
                  </div>
                </td>
              </tr>
            @empty
              <tr><td colspan="7" class="mute">No money receipts matched{{ $q !== '' ? ' "' . $q . '"' : '' }}.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  @endif
@endif
@endsection
