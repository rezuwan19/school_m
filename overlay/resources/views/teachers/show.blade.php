@extends('layout')
@section('title', $teacher->user->name ?? 'Staff')
@section('content')
<a class="back-link" href="{{ route('teachers.index') }}">&larr; Staff Directory</a>

@php($curRoleName = $teacher->primaryRoleName())
@php($curRoleLabel = $roleSvc->roleLabel($curRoleName))
@php($isHead = $curRoleName === 'head_teacher')
@php($isTeaching = $teacher->isTeachingStaff())
@php($specLabel = $teacher->specialistLabel())
@php($photoDoc = $documentsByType->get('teacher_photo'))

@if (! empty($pendingProfileRequest))
  @php($pDiffs = $pendingProfileRequest->changedFields())
  @php($pDocs = $pendingProfileRequest->proposed_documents ?? [])
  @php($canReviewThis = (int) $pendingProfileRequest->submitted_by !== (int) auth()->id() || auth()->user()?->hasAnyRole(['super_admin', 'principal']))
  <div class="card" style="border:2px solid var(--warn);background:rgba(245,158,11,.06)">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.75rem">
      <div>
        <span class="tag warn">Pending Profile Update Request #{{ $pendingProfileRequest->id }}</span>
        <h2 style="margin:.35rem 0 .2rem">{{ $teacher->user->name ?? $teacher->uid }} Requested Profile Changes</h2>
        <p class="mute" style="margin:0">These changes are NOT visible yet. Approve below to publish them to the live profile &amp; ID card.</p>
        @if ($pendingProfileRequest->teacher_note)
          <div style="margin-top:.35rem;font-size:.84rem"><strong>Note:</strong> "{{ $pendingProfileRequest->teacher_note }}"</div>
        @endif
      </div>
    </div>

    <div class="inset-panel" style="margin-top:.75rem;font-size:.84rem">
      @if (! empty($pDiffs))
        <ul style="margin:0 0 .5rem;padding-left:1.2rem">
          @foreach ($pDiffs as $d)
            <li><strong>{{ $d['label'] }}:</strong> <span class="mute">{{ $d['old'] }}</span> &rarr; <strong>{{ $d['new'] }}</strong></li>
          @endforeach
        </ul>
      @endif
      @if (! empty($pDocs))
        <div style="display:flex;flex-wrap:wrap;gap:.85rem;margin-top:.4rem">
          @foreach ($pDocs as $dKey => $dMeta)
            <div style="display:flex;align-items:center;gap:.5rem;padding:.35rem .6rem;background:var(--surface);border-radius:8px;border:1px solid var(--border)">
              @if ($dKey === 'teacher_photo')
                <img src="{{ route('my_profile.request_doc', [$pendingProfileRequest->id, $dKey]) }}" alt="Staged photo" style="width:44px;height:44px;object-fit:cover;border-radius:8px">
              @endif
              <div>
                <div style="font-weight:600">{{ $docTypes[$dKey]['label'] ?? $dKey }}</div>
                <a href="{{ route('my_profile.request_doc', [$pendingProfileRequest->id, $dKey]) }}" target="_blank">Preview {{ $dMeta['original_name'] ?? 'file' }}</a>
              </div>
            </div>
          @endforeach
        </div>
      @endif
    </div>

    @if ($canReviewThis)
      <form method="post" action="{{ route('my_profile.review', $pendingProfileRequest->id) }}" class="row" style="margin-top:.8rem;align-items:center">
        @csrf
        <div style="flex:2">
          <input name="review_remarks" placeholder="Optional approval or rejection note" style="width:100%">
        </div>
        <div class="fit" style="display:flex;gap:.45rem">
          <button type="submit" name="decision" value="approve">Approve &amp; Publish</button>
          <button type="submit" name="decision" value="reject" class="bad">Reject</button>
        </div>
      </form>
    @endif
  </div>
@endif

@if (session('generated_credentials'))
  @php($cred = session('generated_credentials'))
  <div class="card" style="border:2px solid var(--ok);background:rgba(22,163,74,.06)">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.75rem">
      <div>
        <span class="tag ok" style="margin-bottom:.35rem">{{ $cred['title'] ?? 'Login Credentials Ready' }}</span>
        <h2 style="margin:.15rem 0 .35rem">Share These Login Details with {{ $cred['name'] }}</h2>
        <p class="mute" style="margin:0">The teacher can sign in at <code>{{ url('/login') }}</code> using Email, Mobile Number, or Staff ID, and change their password anytime from <strong>My Account</strong>.</p>
      </div>
      <button type="button" class="sec sm" id="copyCredBtn">Copy login details</button>
    </div>
    <div class="inset-panel" id="credCopyText" style="margin-top:.75rem;font-family:monospace;font-size:.88rem;line-height:1.6">
      <div><strong>Portal URL:</strong> {{ url('/login') }}</div>
      <div><strong>Name:</strong> {{ $cred['name'] }}</div>
      <div><strong>Login ID (any of these):</strong> {{ $cred['email'] }}@if(!empty($cred['phone'])) &nbsp;|&nbsp; {{ $cred['phone'] }}@endif &nbsp;|&nbsp; {{ $cred['uid'] }} &nbsp;|&nbsp; {{ $cred['employee_no'] }}</div>
      <div><strong>Temporary Password:</strong> <span style="font-size:1.05rem;font-weight:700;padding:.1rem .45rem;border-radius:6px;background:rgba(22,163,74,.16)">{{ $cred['password'] }}</span></div>
    </div>
  </div>
@endif

<div class="card">
  <div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.75rem">
    <div style="display:flex;align-items:center;gap:.9rem">
      @if ($photoDoc)
        <img src="{{ route('teachers.documents.show', [$teacher->uid, $photoDoc->id]) }}" alt="{{ $teacher->user->name ?? '' }}" style="width:68px;height:68px;border-radius:14px;object-fit:cover;border:1px solid var(--border)">
      @else
        <div class="user-avatar" style="width:64px;height:64px;border-radius:14px;font-size:1.45rem">{{ mb_strtoupper(mb_substr($teacher->user->name ?? 'T', 0, 1)) }}</div>
      @endif
      <div>
        <div class="uid">{{ $teacher->uid }}</div>
        <h1 style="margin:.35rem 0 .25rem">{{ $teacher->user->name ?? '-' }} @if ($teacher->name_bn)<small class="mute" style="font-weight:500">({{ $teacher->name_bn }})</small>@endif</h1>
        <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.35rem">
          <span class="tag {{ $teacher->status === 'active' ? 'ok' : 'bad' }}">{{ $teacher->status }}</span>
          <span class="tag {{ $isHead ? 'ok' : ($isTeaching ? '' : 'warn') }}">{{ $curRoleLabel }}</span>
          @if ($specLabel)<span class="tag ok">Specialist: {{ $specLabel }}</span>@endif
          @if ($teacher->designation && $teacher->designation !== $curRoleLabel)<span class="tag">{{ $teacher->designation }}</span>@endif
          @if ($teacher->blood_group)<span class="tag num">{{ $teacher->blood_group }}</span>@endif
          @if ($teacher->religion)<span class="tag">{{ $teacher->religion }}</span>@endif
        </div>
      </div>
    </div>
    <div class="page-actions">
      <a class="btn sec sm" href="{{ route('teachers.edit', $teacher->uid) }}">Edit info &amp; documents</a>
      <a class="btn sec sm" href="#login-access">Reset password</a>
      <a class="btn sec sm" href="{{ route('teachers.idcard', $teacher->uid) }}" target="_blank">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
        ID card (with barcode)
      </a>
    </div>
  </div>
  <p class="mute num" style="margin-top:.8rem">Employee no.: {{ $teacher->employee_no }} &middot; Email: {{ $teacher->user->email ?? '-' }} &middot; Phone: {{ $teacher->phone ?? '-' }} &middot; Joined: {{ $teacher->joined_on?->toDateString() ?? '-' }}</p>

  @if ($canAppointHead && $teacher->user)
    <div class="divider"></div>
    <form method="post" action="{{ route('teachers.role', $teacher->uid) }}" class="row">@csrf
      <div>
        <label>Staff Role / Position</label>
        <select name="role" style="width:100%">
          <optgroup label="Teaching Staff">
            @foreach ($roleOptions['teaching'] as $rKey => $rLabel)
              <option value="{{ $rKey }}" @selected($curRoleName === $rKey)>{{ $rLabel }}</option>
            @endforeach
          </optgroup>
          <optgroup label="General / Support Staff">
            @foreach ($roleOptions['general'] as $rKey => $rLabel)
              <option value="{{ $rKey }}" @selected($curRoleName === $rKey)>{{ $rLabel }}</option>
            @endforeach
          </optgroup>
        </select>
      </div>
      <div class="fit"><button class="sec">Update role</button></div>
    </form>
  @endif

  @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']) && $isTeaching && ! $isHead)
    <div class="divider"></div>
    <form method="post" action="{{ route('teachers.attendance_scope', $teacher->uid) }}" class="row" style="align-items:center">@csrf
      <div>
        <label class="check-label">
          <input type="checkbox" name="can_take_all_attendance" value="1" @checked($teacher->can_take_all_attendance)>
          <span>Allow taking manual student attendance across all classes in Attendance Report (Principal / Headmaster delegation)</span>
        </label>
      </div>
      <div class="fit"><button class="sec sm">Save class attendance scope</button></div>
    </form>
  @endif

  @if (auth()->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']) && $teacher->user && ! $teacher->user->hasAnyRole(['super_admin', 'principal', 'head_teacher']))
    <div class="divider"></div>
    <form method="post" action="{{ route('teachers.attendance_print_access', $teacher->uid) }}" class="row" style="align-items:center">@csrf
      <div>
        <label class="check-label">
          <input type="checkbox" name="allow_attendance_print" value="1" @checked($teacher->user->hasDirectPermission('attendance.print'))>
          <span><strong>Attendance PDF Print Access:</strong> Allow this staff member (e.g. Computer Operator) to print &amp; download Daily/Monthly Teacher &amp; Student Attendance PDFs (<code>/attendance/print</code>)</span>
        </label>
      </div>
      <div class="fit"><button class="sec sm">Save PDF print access</button></div>
    </form>
  @endif

  @if (auth()->user()?->hasRole('super_admin') && $teacher->user)
    <div class="divider"></div>
    <form method="post" action="{{ route('teachers.scanner_access', $teacher->uid) }}" class="row" style="align-items:center">@csrf
      <div>
        <label class="check-label">
          <input type="checkbox" name="allow_scanner" value="1" @checked($teacher->user->hasDirectPermission('attendance.scan'))>
          <span><strong>Super Admin Only:</strong> Authorize this account to operate the inbuilt Attendance Scanner (<code>/attendance/scan</code>)</span>
        </label>
      </div>
      <div class="fit"><button class="sec sm">Save scanner access</button></div>
    </form>
  @endif
</div>

{{-- ADMIN LOGIN & PASSWORD RESET PANEL --}}
@php($canResetThisPw = ! ($isHead && ! auth()->user()?->hasAnyRole(['super_admin', 'principal']) && (int) $teacher->user_id !== (int) auth()->id()))
@if ($canResetThisPw)
<div class="card" id="login-access">
  <div class="card-header">
    <div>
      <span class="eyebrow">Portal Login &amp; Password Recovery</span>
      <h2>Teacher / Staff Login Access &amp; Password Reset</h2>
      <p class="mute" style="margin-top:.15rem">
        Can log in using <strong>Email</strong> (<span class="num">{{ $teacher->user->email ?? '-' }}</span>)@if ($teacher->phone), <strong>Mobile</strong> (<span class="num">{{ $teacher->phone }}</span>)@endif, <strong>Staff ID</strong> (<span class="num">{{ $teacher->uid }}</span>), or <strong>Employee No.</strong> (<span class="num">{{ $teacher->employee_no }}</span>).
      </p>
    </div>
    <span class="tag {{ ($teacher->user?->is_active && $teacher->status === 'active') ? 'ok' : 'bad' }}">
      {{ ($teacher->user?->is_active && $teacher->status === 'active') ? 'Login Active' : 'Login Disabled' }}
    </span>
  </div>

  <div class="grid grid-2" style="gap:.85rem">
    <div class="inset-panel" style="display:flex;flex-direction:column;justify-content:space-between;gap:.65rem">
      <div>
        <strong>Forgot Password? (1-Click Quick Reset)</strong>
        <p class="mute" style="font-size:.82rem;margin-top:.2rem">Reset back to default (<strong>{{ $teacher->phone ?: '12345678' }}</strong>) or generate a random temporary password to give to the teacher.</p>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:.45rem">
        <form method="post" action="{{ route('teachers.reset_password', $teacher->uid) }}" class="inline">
          @csrf
          <input type="hidden" name="mode" value="default">
          <button type="submit" class="sec">Reset to Default ({{ $teacher->phone ?: '12345678' }})</button>
        </form>
        <form method="post" action="{{ route('teachers.reset_password', $teacher->uid) }}" class="inline">
          @csrf
          <input type="hidden" name="mode" value="auto">
          <button type="submit" class="sec">Random Password</button>
        </form>
      </div>
    </div>

    <div class="inset-panel">
      <strong>Set a Custom Password</strong>
      <p class="mute" style="font-size:.82rem;margin:.2rem 0 .55rem">Enter a specific password (8+ characters) for this account.</p>
      <form method="post" action="{{ route('teachers.reset_password', $teacher->uid) }}" class="row" style="align-items:end">
        @csrf
        <input type="hidden" name="mode" value="custom">
        <div style="flex:1">
          <input type="text" name="new_password" minlength="8" required placeholder="Type new password (8+ chars)" autocomplete="new-password" style="width:100%">
        </div>
        <div class="fit">
          <button type="submit">Set Password</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endif

@if (! empty($attendanceHistory))
<div class="card" id="attendance-history" style="margin-bottom:1rem">
  <div class="card-header">
    <div>
      <span class="eyebrow">Date-by-Date Attendance</span>
      <h2>Monthly Attendance History — {{ $attendanceHistory['month_label'] }}</h2>
    </div>
    <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
      @can('attendance.print')
        <a class="btn sm" target="_blank" href="{{ route('attendance.print.sheet', ['type' => 'teacher', 'period' => 'monthly', 'month' => $attendanceHistory['month'], 'teacher_uid' => $teacher->uid]) }}">Print PDF</a>
      @endcan
      <form method="get" action="{{ route('teachers.show', $teacher->uid) }}#attendance-history" class="inline" style="display:flex;gap:.4rem;align-items:center">
        <input type="month" name="att_month" value="{{ $attendanceHistory['month'] }}">
        <button type="submit" class="sec sm">Show Month</button>
      </form>
    </div>
  </div>

  <div style="display:flex;flex-wrap:wrap;gap:.45rem;margin-bottom:.85rem">
    <span class="tag ok num">Attended: {{ $attendanceHistory['counts']['attended'] }}</span>
    <span class="tag ok num">On Time: {{ $attendanceHistory['counts']['present'] }}</span>
    <span class="tag warn num">Late: {{ $attendanceHistory['counts']['late'] }}</span>
    <span class="tag bad num">Absent: {{ $attendanceHistory['counts']['absent'] }}</span>
    <span class="tag warn num">Leave: {{ $attendanceHistory['counts']['leave'] }}</span>
    <span class="tag num">Holiday: {{ $attendanceHistory['counts']['holiday'] }}</span>
    @if ($attendanceHistory['counts']['incomplete_punch'] > 0)
      <span class="tag warn num">Incomplete: {{ $attendanceHistory['counts']['incomplete_punch'] }}</span>
    @endif
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Day</th>
          <th>Status</th>
          <th>Check-In</th>
          <th>Check-Out</th>
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($attendanceHistory['days'] as $dRow)
          <tr>
            <td class="num"><strong>{{ $dRow['date'] }}</strong></td>
            <td>{{ $dRow['day'] }}</td>
            <td>
              <span class="tag {{ $dRow['status'] === 'present' ? 'ok' : (in_array($dRow['status'], ['late', 'holiday', 'leave', 'half_day', 'incomplete_punch'], true) ? 'warn' : 'bad') }}">
                {{ ucfirst(str_replace('_', ' ', $dRow['status'])) }}
              </span>
              @if ($dRow['late_minutes'] > 0)<span class="tag warn num" style="margin-left:.2rem">+{{ $dRow['late_minutes'] }}m</span>@endif
              @if ($dRow['early_leave_minutes'] > 0)<span class="tag warn num" style="margin-left:.2rem">Early -{{ $dRow['early_leave_minutes'] }}m</span>@endif
            </td>
            <td class="num"><strong>{{ $dRow['check_in'] ?? '-' }}</strong></td>
            <td class="num">{{ $dRow['check_out'] ?? '-' }}</td>
            <td class="mute" style="font-size:.82rem">{{ $dRow['holiday_title'] ?? $dRow['source'] }}</td>
          </tr>
        @empty
          <tr><td colspan="6" class="mute">No attendance dates recorded for this month yet.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

<div class="card">
  <div class="card-header">
    <h2>Personal, Identity, Address &amp; Emergency Details</h2>
    <a class="btn sec sm" href="{{ route('teachers.edit', $teacher->uid) }}">Update details</a>
  </div>
  <div class="table-wrap">
    <table class="kv-table">
      <tr>
        <th>NID Card No.</th>
        <td class="num">{{ $canSensitive ? ($teacher->nid_no ?? '-') : 'Restricted' }}</td>
        <th>Birth Certificate No.</th>
        <td class="num">{{ $canSensitive ? ($teacher->birth_certificate_no ?? '-') : 'Restricted' }}</td>
      </tr>
      <tr>
        <th>Date of Birth</th>
        <td class="num">{{ $teacher->date_of_birth?->toDateString() ?? '-' }}</td>
        <th>Gender &amp; Marital</th>
        <td>{{ $teacher->gender ? ucfirst($teacher->gender) : '-' }} / {{ $teacher->marital_status ? ucfirst($teacher->marital_status) : '-' }}</td>
      </tr>
      <tr>
        <th>Father's Name</th>
        <td>{{ $teacher->father_name ?? '-' }}</td>
        <th>Mother's Name</th>
        <td>{{ $teacher->mother_name ?? '-' }}</td>
      </tr>
      <tr>
        <th>Qualification</th>
        <td>{{ $teacher->qualification ?? '-' }}</td>
        <th>Religion &amp; Blood</th>
        <td>{{ $teacher->religion ?? '-' }} / <span class="num">{{ $teacher->blood_group ?? '-' }}</span></td>
      </tr>
      <tr>
        <th>Telegram Chat ID</th>
        <td colspan="3" class="num">
          @if ($teacher->telegram_chat_id)
            <span class="tag ok">{{ $teacher->telegram_chat_id }}</span>
            <span class="mute" style="margin-left:.35rem;font-size:.8rem">Personal Check-In &amp; Check-Out alerts active</span>
          @else
            <span class="mute">Not set — <a href="{{ route('teachers.edit', $teacher->uid) }}">Add Chat ID</a> to enable personal IN/OUT Telegram alerts</span>
          @endif
        </td>
      </tr>
      <tr>
        <th>Present Address</th>
        <td colspan="3">{{ $teacher->formatAddress($teacher->present_address) ?: '-' }}</td>
      </tr>
      <tr>
        <th>Permanent Address</th>
        <td colspan="3">
          {{ $teacher->permanent_same_as_present ? ($teacher->formatAddress($teacher->present_address) ?: '-') : ($teacher->formatAddress($teacher->permanent_address) ?: '-') }}
          @if ($teacher->permanent_same_as_present)<span class="tag">Same as present</span>@endif
        </td>
      </tr>
      <tr>
        <th>Emergency Contact</th>
        <td colspan="3">
          <strong>{{ $teacher->emergency_contact_name ?? '-' }}</strong>
          @if ($teacher->emergency_contact_relation)<span class="mute">({{ $teacher->emergency_contact_relation }})</span>@endif
          @if ($teacher->emergency_contact_mobile) &middot; <span class="num">{{ $teacher->emergency_contact_mobile }}</span>@endif
          @if ($teacher->emergency_contact_alt_mobile) &middot; Alt: <span class="num">{{ $teacher->emergency_contact_alt_mobile }}</span>@endif
        </td>
      </tr>
    </table>
  </div>

  @if ($canSensitive)
  <div class="divider"></div>
  <h3>Private Documents (Photo, NID, Birth Certificate &amp; Academic)</h3>
  <div class="grid grid-2" style="margin-top:.6rem">
    @foreach ($docTypes as $docKey => $docMeta)
      @php($doc = $documentsByType->get($docKey))
      <div class="inset-panel" style="display:flex;flex-direction:column;justify-content:space-between;gap:.55rem">
        <div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem">
            <strong>{{ $docMeta['label'] }}</strong>
            <span class="tag {{ $doc ? 'ok' : '' }}">{{ $doc ? 'Uploaded' : 'Missing' }}</span>
          </div>
          @if ($doc)
            <div style="display:flex;align-items:center;gap:.65rem;margin-top:.5rem">
              @if ($doc->isImage())
                <a href="{{ route('teachers.documents.show', [$teacher->uid, $doc->id]) }}" target="_blank">
                  <img src="{{ route('teachers.documents.show', [$teacher->uid, $doc->id]) }}" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border)">
                </a>
              @endif
              <div style="font-size:.82rem;min-width:0">
                <div style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $doc->original_name }}</div>
                <div style="display:flex;gap:.5rem;margin-top:.2rem">
                  <a href="{{ route('teachers.documents.show', [$teacher->uid, $doc->id]) }}" target="_blank">Preview</a>
                  <a href="{{ route('teachers.documents.show', [$teacher->uid, $doc->id, 'download' => 1]) }}">Download</a>
                </div>
              </div>
            </div>
          @endif
        </div>
        <div data-upload-wrap style="border-top:1px solid var(--border);padding-top:.45rem">
          <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.4rem">
            <form method="post" action="{{ route('teachers.documents.store', $teacher->uid) }}" enctype="multipart/form-data" style="display:flex;align-items:center;gap:.35rem;flex:1">
              @csrf
              <input type="hidden" name="doc_type" value="{{ $docKey }}">
              <input
                type="file"
                name="file"
                accept="{{ $docMeta['accept'] }}"
                data-allowed-exts="{{ $docMeta['mimes'] }}"
                data-max-bytes="{{ \App\Services\Teachers\TeacherDocumentService::MAX_FILE_SIZE_BYTES }}"
                required
                style="font-size:.78rem;width:100%"
              >
              <button type="submit" class="sec sm">{{ $doc ? 'Replace' : 'Upload' }}</button>
            </form>
            @if ($doc)
              <form method="post" action="{{ route('teachers.documents.destroy', [$teacher->uid, $doc->id]) }}" data-confirm="Remove {{ $docMeta['label'] }}?">
                @csrf @method('DELETE')
                <button type="submit" class="bad sm">Remove</button>
              </form>
            @endif
          </div>
          <div class="mute" style="font-size:.73rem;margin-top:.25rem">Allowed: {{ strtoupper(str_replace(',', ', ', $docMeta['mimes'])) }} · Max {{ \App\Services\Teachers\TeacherDocumentService::MAX_FILE_SIZE_MB }} MB</div>
          <div data-file-error style="color:var(--danger,#c62828);font-size:.78rem;margin-top:.25rem;display:none"></div>
        </div>
      </div>
    @endforeach
  </div>
  @endif
</div>

@if ($isTeaching)
<div class="card">
  <h2>Dedicated Class Teacher Assignment</h2>
  <p class="mute" style="margin-bottom:.55rem">Each class/section has one designated Class Teacher.</p>
  <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.75rem">
    @forelse ($headed as $s)<span class="tag ok">Class Teacher: {{ $s->label() }}</span>@empty<span class="mute">Not assigned as Class Teacher of any section</span>@endforelse
  </div>
  <form method="post" action="{{ route('teachers.head', $teacher->uid) }}" class="row">@csrf
    <div><label>Assign as Class Teacher of section</label><select name="section_id" style="width:100%">@foreach ($sections as $s)<option value="{{ $s->id }}">{{ $s->label() }}</option>@endforeach</select></div>
    <div class="fit"><button class="sec">Assign</button></div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2>Class-wise Subject Assignments ({{ $year?->name }})</h2>
      <p class="mute" style="margin-top:.15rem">
        @if ($specLabel)
          Specialist Subject: <strong>{{ $specLabel }}</strong> (pre-selected below for main classes — add a second group for any class where they teach a different subject).
        @else
          Select which classes take their main subject, and add another group if they teach a different subject in specific classes.
        @endif
      </p>
    </div>
    <span class="tag num">{{ $assignments->count() }} total</span>
  </div>

  <div class="table-wrap" style="margin-bottom:1.1rem">
    <table>
      <thead><tr><th>Year</th><th>Class / Section</th><th>Subject</th><th>Paper / Code</th><th></th></tr></thead>
      <tbody>
      @forelse ($assignments as $a)
        <tr>
          <td class="num">{{ $a->year }}</td>
          <td><strong>{{ $a->class }} - {{ $a->section }}</strong></td>
          <td>
            <strong>{{ $a->subject }}</strong>
            @if (str_ends_with($a->subject, '- I') || str_contains($a->subject, '1st'))
              <span class="tag">1st Paper</span>
            @elseif (str_ends_with($a->subject, '- II') || str_contains($a->subject, '2nd'))
              <span class="tag">2nd Paper</span>
            @endif
          </td>
          <td class="num mute">{{ $a->subject_code ?? '-' }}{{ $a->pair_key ? ' · ' . $a->pair_key : '' }}</td>
          <td style="text-align:right">
            <form method="post" action="{{ route('teachers.assign.remove', [$teacher->uid, $a->id]) }}" class="inline">@csrf @method('DELETE')
              <button class="bad-soft sm">Remove</button>
            </form>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="mute">No subject assignments yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>

  {{-- Multi-group Class × Subject Assignment Builder --}}
  <form method="post" action="{{ route('teachers.assign', $teacher->uid) }}" id="multiAssignForm">@csrf
    <div id="assignmentGroupsWrap">
      <div class="inset-panel assign-group-block" data-group-index="0" style="margin-bottom:.75rem">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.55rem">
          <span class="eyebrow">Assignment Group #1 — Pick Class(es) &amp; Subject(s)</span>
        </div>

        <div style="margin-bottom:.7rem">
          <div style="font-size:.82rem;font-weight:600;margin-bottom:.35rem">1. Select one or more Classes / Sections:</div>
          <div style="display:flex;flex-wrap:wrap;gap:.35rem .85rem">
            @foreach ($sections as $s)
              <label class="check-label">
                <input type="checkbox" data-field="section_ids" name="groups[0][section_ids][]" value="{{ $s->id }}">
                <span>{{ $s->label() }}</span>
              </label>
            @endforeach
          </div>
        </div>

        <div>
          <div style="font-size:.82rem;font-weight:600;margin-bottom:.35rem">2. Select Subject(s) taught in those classes (including 1st / 2nd Paper):</div>
          <div style="display:flex;flex-wrap:wrap;gap:.35rem .85rem">
            @foreach ($subjects as $sub)
              <label class="check-label">
                <input type="checkbox" data-field="subject_ids" name="groups[0][subject_ids][]" value="{{ $sub->id }}" @checked((int) $teacher->primary_subject_id === (int) $sub->id)>
                <span>
                  {{ $sub->name }}
                  @if ($sub->code)<small class="mute num">({{ $sub->code }})</small>@endif
                </span>
              </label>
            @endforeach
          </div>
        </div>
      </div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:.55rem;align-items:center">
      <button type="button" class="sec sm" id="addAssignGroupBtn">+ Add another class-subject group (e.g. Class 9-10 English)</button>
      <button type="submit">Save subject assignments</button>
    </div>
  </form>

  <details class="apple-disclosure">
    <summary>+ Create a new subject (Single or 1st &amp; 2nd Paper)</summary>
    <form method="post" action="{{ route('teachers.subjects.store') }}" class="row">@csrf
      <div style="flex:2">
        <label>Subject name *</label>
        <input name="name" placeholder="e.g. General Science or Bangla" required style="width:100%">
      </div>
      <div>
        <label>Paper option</label>
        <select name="paper_mode" style="width:100%">
          <option value="single">Single subject</option>
          <option value="both">Both 1st Paper (- I) &amp; 2nd Paper (- II)</option>
        </select>
      </div>
      <div>
        <label>Code (optional)</label>
        <input name="code" placeholder="e.g. 127" style="width:100%">
      </div>
      <div>
        <label>CQ / MCQ / Prac</label>
        <div style="display:flex;gap:.3rem">
          <input type="number" name="board_cq" value="70" min="0" style="width:4.2rem" title="CQ">
          <input type="number" name="board_mcq" value="30" min="0" style="width:4.2rem" title="MCQ">
          <input type="number" name="board_practical" value="0" min="0" style="width:4.2rem" title="Practical">
        </div>
      </div>
      <div class="fit"><button class="sec">Add subject</button></div>
    </form>
  </details>
</div>
@endif

<div class="card">
  <h2>History</h2>
  <div class="table-wrap">
    <table>
      <tbody>
      @foreach ($events as $ev)<tr><td class="num" style="width:7.5rem">{{ $ev->occurred_on->toDateString() }}</td><td><strong>{{ $ev->event }}</strong></td></tr>@endforeach
      </tbody>
    </table>
  </div>
  <div class="divider"></div>
  @if ($teacher->status === 'active')
  <form method="post" action="{{ route('teachers.left', $teacher->uid) }}" class="row">@csrf
    <div><label>Date left</label><input type="date" name="left_on" value="{{ today()->toDateString() }}" style="width:100%"></div>
    <div style="flex:3"><label>Reason</label><input name="reason" style="width:100%"></div>
    <div class="fit"><button class="bad">Mark as "Left" (login disabled)</button></div>
  </form>
  @else
  <form method="post" action="{{ route('teachers.readmit', $teacher->uid) }}">@csrf<button class="sec">Re-activate</button></form>
  @endif
</div>

@push('scripts')
<script>
(function () {
  const wrap = document.getElementById('assignmentGroupsWrap');
  const addBtn = document.getElementById('addAssignGroupBtn');
  if (!wrap || !addBtn) return;

  let nextIdx = 1;
  addBtn.addEventListener('click', () => {
    const first = wrap.querySelector('.assign-group-block');
    const clone = first.cloneNode(true);
    const idx = nextIdx++;
    clone.dataset.groupIndex = String(idx);
    const header = clone.querySelector('.eyebrow');
    header.textContent = 'Assignment Group #' + (idx + 1) + ' — Pick Class(es) & Subject(s)';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'ghost sm';
    removeBtn.textContent = 'Remove group';
    removeBtn.addEventListener('click', () => clone.remove());
    header.parentElement.appendChild(removeBtn);

    clone.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
      cb.checked = false;
      const field = cb.dataset.field;
      cb.name = 'groups[' + idx + '][' + field + '][]';
    });

    wrap.appendChild(clone);
  });
})();

(function () {
  const copyBtn = document.getElementById('copyCredBtn');
  const credBox = document.getElementById('credCopyText');
  if (!copyBtn || !credBox) return;
  copyBtn.addEventListener('click', () => {
    const txt = credBox.innerText.trim();
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(txt).then(() => {
        copyBtn.textContent = 'Copied!';
        setTimeout(() => { copyBtn.textContent = 'Copy login details'; }, 2000);
      });
    }
  });
})();
</script>
@endpush
@endsection
