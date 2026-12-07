@extends('layout')
@section('title', 'My Staff Profile')
@section('content')
@php
  $pendingData = $pendingRequest?->proposed_data ?? null;
  $pendingDocs = $pendingRequest?->proposed_documents ?? [];
  $val = function (string $field, $fallback = '') use ($teacher, $pendingData) {
      $old = old($field);
      if ($old !== null) {
          return $old;
      }
      if (is_array($pendingData) && array_key_exists($field, $pendingData)) {
          return $pendingData[$field] ?? $fallback;
      }
      if ($field === 'name') {
          return $teacher->user?->name ?? $fallback;
      }
      if ($field === 'email') {
          return $teacher->user?->email ?? $fallback;
      }
      $v = data_get($teacher, $field);
      if ($v instanceof \Carbon\CarbonInterface) {
          return $v->toDateString();
      }
      return $v ?? $fallback;
  };
  $presAddr = old('present_address', $pendingData['present_address'] ?? ($teacher->present_address ?? []));
  $permAddr = old('permanent_address', $pendingData['permanent_address'] ?? ($teacher->permanent_address ?? []));
  $sameAddr = (bool) old('permanent_same_as_present', $pendingData['permanent_same_as_present'] ?? $teacher->permanent_same_as_present);
  $livePhoto = $existingDocs->get('teacher_photo');
@endphp

<div class="page-head">
  <div>
    <h1>My Full Profile &amp; Documents</h1>
    <p class="page-head-sub">
      Update your personal details, photo, NID, qualification, address &amp; emergency contacts (A to Z).
      <strong>Changes go live after Headmaster, Principal, or Super Admin approval.</strong>
    </p>
  </div>
  <div class="page-actions">
    <a class="btn sec sm" href="{{ route('account.edit') }}#change-password">Change Password</a>
    <a class="btn sec sm" href="{{ route('attendance.mine') }}">My Attendance</a>
  </div>
</div>

{{-- Currently Approved Live Summary --}}
<div class="card" style="padding:1rem 1.2rem">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.85rem">
    <div style="display:flex;align-items:center;gap:.85rem">
      @if ($livePhoto)
        <img src="{{ route('teachers.documents.show', [$teacher->uid, $livePhoto->id]) }}" alt="" style="width:60px;height:60px;border-radius:14px;object-fit:cover;border:1px solid var(--border)">
      @else
        <div class="user-avatar" style="width:58px;height:58px;border-radius:14px;font-size:1.3rem">{{ mb_strtoupper(mb_substr($teacher->user->name ?? 'S', 0, 1)) }}</div>
      @endif
      <div>
        <div class="eyebrow">Currently Visible (Approved Profile)</div>
        <div style="font-size:1.05rem;font-weight:700;margin-top:.15rem">{{ $teacher->user->name ?? '-' }} @if ($teacher->name_bn)<span class="mute">({{ $teacher->name_bn }})</span>@endif</div>
        <div class="mute num" style="font-size:.82rem;margin-top:.15rem">
          ID: <span class="uid">{{ $teacher->uid }}</span> &middot; Emp: {{ $teacher->employee_no }} &middot; {{ $teacher->designation ?? 'Staff' }} &middot; {{ $teacher->phone ?: ($teacher->user->email ?? '-') }}
        </div>
      </div>
    </div>
    <span class="tag ok">Live Approved Data</span>
  </div>
</div>

{{-- Pending Request Banner --}}
@if ($pendingRequest)
  @php($diffs = $pendingRequest->changedFields())
  <div class="card" style="border:2px solid var(--warn);background:rgba(245,158,11,.06)">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.75rem">
      <div>
        <span class="tag warn">Pending Approval</span>
        <h2 style="margin:.35rem 0 .2rem">Your Profile Update Request #{{ $pendingRequest->id }} is Awaiting Approval</h2>
        <p class="mute" style="margin:0">Submitted {{ $pendingRequest->updated_at?->diffForHumans() }}. Your current profile stays unchanged until Headmaster, Principal, or Super Admin approves this request. You can still revise and resubmit below.</p>
      </div>
      <form method="post" action="{{ route('my_profile.cancel') }}" data-confirm="Cancel your pending profile update request?">
        @csrf @method('DELETE')
        <button type="submit" class="bad-soft sm">Withdraw Request</button>
      </form>
    </div>

    @if (! empty($diffs) || ! empty($pendingDocs))
      <div class="inset-panel" style="margin-top:.75rem;font-size:.83rem">
        <strong>Requested Changes Waiting for Review:</strong>
        <ul style="margin:.35rem 0 0;padding-left:1.2rem">
          @foreach ($diffs as $d)
            <li><strong>{{ $d['label'] }}:</strong> <span class="mute">{{ $d['old'] }}</span> &rarr; <strong>{{ $d['new'] }}</strong></li>
          @endforeach
          @foreach ($pendingDocs as $dKey => $dMeta)
            <li>
              <strong>New {{ $docTypes[$dKey]['label'] ?? $dKey }}:</strong>
              <a href="{{ route('my_profile.request_doc', [$pendingRequest->id, $dKey]) }}" target="_blank">{{ $dMeta['original_name'] ?? 'Uploaded file' }} (Preview)</a>
            </li>
          @endforeach
        </ul>
      </div>
    @endif
  </div>
@endif

{{-- Full A-to-Z Self-Profile Update Form --}}
<form method="post" action="{{ route('my_profile.submit') }}" enctype="multipart/form-data">
  @csrf

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Step 1 · Basic &amp; Contact</span>
        <h2>Name, Contact &amp; Employment Details</h2>
      </div>
    </div>
    <div class="row">
      <div>
        <label for="mp_name">Full Name (English) *</label>
        <input id="mp_name" name="name" value="{{ $val('name') }}" required style="width:100%">
      </div>
      <div>
        <label for="mp_name_bn">Full Name in Bengali</label>
        <input id="mp_name_bn" name="name_bn" value="{{ $val('name_bn') }}" placeholder="বাংলা নাম" style="width:100%">
      </div>
      <div>
        <label for="mp_email">Login Email *</label>
        <input id="mp_email" type="email" name="email" value="{{ $val('email') }}" required style="width:100%">
      </div>
      <div>
        <label for="mp_phone">Mobile Number</label>
        <input id="mp_phone" name="phone" value="{{ $val('phone') }}" placeholder="01XXXXXXXXX" style="width:100%">
      </div>
    </div>

    <div class="row" style="margin-top:.55rem">
      <div>
        <label>Permanent Staff ID (Fixed)</label>
        <input value="{{ $teacher->uid }} (Emp: {{ $teacher->employee_no }})" readonly style="width:100%;opacity:.7">
      </div>
      <div>
        <label for="mp_desig">Designation</label>
        <input id="mp_desig" name="designation" value="{{ $val('designation') }}" placeholder="e.g. Assistant Teacher" style="width:100%">
      </div>
      <div>
        <label for="mp_joined">Joining Date</label>
        <input id="mp_joined" type="date" name="joined_on" value="{{ $val('joined_on') }}" style="width:100%">
      </div>
    </div>

    @if ($teacher->isTeachingStaff())
      <div class="inset-panel" style="margin-top:.85rem">
        <div style="font-weight:600;margin-bottom:.4rem">Teaching Specialization</div>
        <div class="grid grid-2">
          <div>
            <label for="mp_sub">Main / Specialist Subject</label>
            <select id="mp_sub" name="primary_subject_id" style="width:100%">
              <option value="">-- Select Main Subject --</option>
              @foreach ($subjects as $sub)
                <option value="{{ $sub->id }}" @selected((int) $val('primary_subject_id', 0) === (int) $sub->id)>{{ $sub->name }}{{ $sub->code ? " ({$sub->code})" : '' }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label for="mp_spec_note">Specialist Title / Note</label>
            <input id="mp_spec_note" name="specialist_note" value="{{ $val('specialist_note') }}" placeholder="e.g. Mathematics Specialist" style="width:100%">
          </div>
        </div>
      </div>
    @endif
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Step 2 · Identity &amp; Family</span>
        <h2>NID, Birth Certificate, Qualification &amp; Personal Info</h2>
      </div>
    </div>

    <div class="row">
      <div>
        <label for="mp_nid">NID Card Number</label>
        <input id="mp_nid" name="nid_no" value="{{ $val('nid_no') }}" placeholder="10 or 17-digit NID" style="width:100%">
      </div>
      <div>
        <label for="mp_bcn">Birth Certificate Number</label>
        <input id="mp_bcn" name="birth_certificate_no" value="{{ $val('birth_certificate_no') }}" placeholder="17-digit Birth Reg. No." style="width:100%">
      </div>
      <div>
        <label for="mp_dob">Date of Birth</label>
        <input id="mp_dob" type="date" name="date_of_birth" value="{{ $val('date_of_birth') }}" style="width:100%">
      </div>
      <div>
        <label for="mp_gender">Gender</label>
        <select id="mp_gender" name="gender" style="width:100%">
          <option value="">Select</option>
          <option value="male" @selected($val('gender') === 'male')>Male</option>
          <option value="female" @selected($val('gender') === 'female')>Female</option>
        </select>
      </div>
    </div>

    <div class="row" style="margin-top:.55rem">
      <div>
        <label for="mp_religion">Religion</label>
        <select id="mp_religion" name="religion" style="width:100%">
          <option value="">Select</option>
          @foreach (\App\Models\Student::RELIGIONS as $rel)
            <option value="{{ $rel }}" @selected($val('religion') === $rel)>{{ $rel }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label for="mp_blood">Blood Group</label>
        <select id="mp_blood" name="blood_group" style="width:100%">
          <option value="">Select</option>
          @foreach (\App\Models\Student::BLOOD_GROUPS as $bg)
            <option value="{{ $bg }}" @selected($val('blood_group') === $bg)>{{ $bg }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label for="mp_marital">Marital Status</label>
        <select id="mp_marital" name="marital_status" style="width:100%">
          <option value="">Select</option>
          <option value="single" @selected($val('marital_status') === 'single')>Single</option>
          <option value="married" @selected($val('marital_status') === 'married')>Married</option>
          <option value="divorced" @selected($val('marital_status') === 'divorced')>Divorced</option>
          <option value="widowed" @selected($val('marital_status') === 'widowed')>Widowed</option>
        </select>
      </div>
      <div>
        <label for="mp_qual">Highest Academic Qualification</label>
        <input id="mp_qual" name="qualification" value="{{ $val('qualification') }}" placeholder="e.g. M.Sc., B.A., M.A., B.Ed." style="width:100%">
      </div>
    </div>

    <div class="row" style="margin-top:.55rem">
      <div>
        <label for="mp_father">Father's Name</label>
        <input id="mp_father" name="father_name" value="{{ $val('father_name') }}" style="width:100%">
      </div>
      <div>
        <label for="mp_mother">Mother's Name</label>
        <input id="mp_mother" name="mother_name" value="{{ $val('mother_name') }}" style="width:100%">
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Step 3 · Address</span>
        <h2>Present &amp; Permanent Address</h2>
      </div>
    </div>

    <div class="inset-panel" style="margin-bottom:1rem">
      <h3 style="margin-bottom:.65rem">Present Address</h3>
      <div class="row">
        <div><label>Division</label><input name="present_address[division]" value="{{ $presAddr['division'] ?? '' }}" data-mpaddr-present="division" style="width:100%"></div>
        <div><label>District</label><input name="present_address[district]" value="{{ $presAddr['district'] ?? '' }}" data-mpaddr-present="district" style="width:100%"></div>
        <div><label>Upazila / Thana</label><input name="present_address[upazila]" value="{{ $presAddr['upazila'] ?? '' }}" data-mpaddr-present="upazila" style="width:100%"></div>
      </div>
      <div class="row">
        <div><label>Post Office</label><input name="present_address[post_office]" value="{{ $presAddr['post_office'] ?? '' }}" data-mpaddr-present="post_office" style="width:100%"></div>
        <div><label>Village / Area</label><input name="present_address[village]" value="{{ $presAddr['village'] ?? '' }}" data-mpaddr-present="village" style="width:100%"></div>
        <div><label>Postal Code</label><input name="present_address[postal_code]" value="{{ $presAddr['postal_code'] ?? '' }}" data-mpaddr-present="postal_code" style="width:100%"></div>
      </div>
      <div class="row">
        <div><label>Full Present Address</label><input name="present_address[full_address]" value="{{ $presAddr['full_address'] ?? '' }}" data-mpaddr-present="full_address" style="width:100%"></div>
      </div>
    </div>

    <div class="inset-panel">
      <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.65rem;margin-bottom:.65rem">
        <h3 style="margin:0">Permanent Address</h3>
        <label class="check-label">
          <input type="checkbox" id="mpSameAddrCheck" name="permanent_same_as_present" value="1" @checked($sameAddr)>
          <span><strong>Permanent Address Same as Present Address</strong></span>
        </label>
      </div>
      <div id="mpPermAddrWrap">
        <div class="row">
          <div><label>Division</label><input name="permanent_address[division]" value="{{ $permAddr['division'] ?? '' }}" data-mpaddr-perm="division" style="width:100%"></div>
          <div><label>District</label><input name="permanent_address[district]" value="{{ $permAddr['district'] ?? '' }}" data-mpaddr-perm="district" style="width:100%"></div>
          <div><label>Upazila / Thana</label><input name="permanent_address[upazila]" value="{{ $permAddr['upazila'] ?? '' }}" data-mpaddr-perm="upazila" style="width:100%"></div>
        </div>
        <div class="row">
          <div><label>Post Office</label><input name="permanent_address[post_office]" value="{{ $permAddr['post_office'] ?? '' }}" data-mpaddr-perm="post_office" style="width:100%"></div>
          <div><label>Village / Area</label><input name="permanent_address[village]" value="{{ $permAddr['village'] ?? '' }}" data-mpaddr-perm="village" style="width:100%"></div>
          <div><label>Postal Code</label><input name="permanent_address[postal_code]" value="{{ $permAddr['postal_code'] ?? '' }}" data-mpaddr-perm="postal_code" style="width:100%"></div>
        </div>
        <div class="row">
          <div><label>Full Permanent Address</label><input name="permanent_address[full_address]" value="{{ $permAddr['full_address'] ?? '' }}" data-mpaddr-perm="full_address" style="width:100%"></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Step 4 · Emergency</span>
        <h2>Emergency Contact Information</h2>
      </div>
    </div>
    <div class="row">
      <div><label>Contact Person Name</label><input name="emergency_contact_name" value="{{ $val('emergency_contact_name') }}" style="width:100%"></div>
      <div><label>Relationship</label><input name="emergency_contact_relation" value="{{ $val('emergency_contact_relation') }}" placeholder="e.g. Spouse / Brother" style="width:100%"></div>
      <div><label>Emergency Mobile Number</label><input name="emergency_contact_mobile" value="{{ $val('emergency_contact_mobile') }}" style="width:100%"></div>
      <div><label>Alternative Mobile Number</label><input name="emergency_contact_alt_mobile" value="{{ $val('emergency_contact_alt_mobile') }}" style="width:100%"></div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Step 5 · Photo &amp; Documents</span>
        <h2>Upload Photograph, NID Card &amp; Certificates</h2>
        <p class="mute" style="margin-top:.15rem">Max 5 MB per file. Photo: JPG, JPEG, PNG. Documents: JPG, JPEG, PNG, PDF. Uploaded files stay staged privately until approved.</p>
      </div>
    </div>

    <div class="grid grid-2">
      @foreach ($docTypes as $docKey => $docMeta)
        @php($existingDoc = $existingDocs->get($docKey))
        @php($stagedDoc = $pendingDocs[$docKey] ?? null)
        <div class="inset-panel">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;margin-bottom:.45rem">
            <label for="mpdoc_{{ $docKey }}" style="margin:0;font-weight:600;color:var(--text)">{{ $docMeta['label'] }}</label>
            <span class="mute" style="font-size:.75rem">{{ strtoupper(str_replace(',', ', ', $docMeta['mimes'])) }} &middot; Max {{ \App\Services\Teachers\TeacherDocumentService::MAX_FILE_SIZE_MB }} MB</span>
          </div>

          @if ($existingDoc)
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.4rem .55rem;background:var(--surface);border-radius:8px;margin-bottom:.45rem;font-size:.81rem">
              <span>Live: <strong>{{ $existingDoc->original_name }}</strong></span>
              <span class="tag ok">Approved</span>
            </div>
          @endif

          @if ($stagedDoc && $pendingRequest)
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.4rem .55rem;background:rgba(245,158,11,.12);border-radius:8px;margin-bottom:.45rem;font-size:.81rem">
              <a href="{{ route('my_profile.request_doc', [$pendingRequest->id, $docKey]) }}" target="_blank">Staged: <strong>{{ $stagedDoc['original_name'] }}</strong></a>
              <span class="tag warn">Pending</span>
            </div>
          @endif

          <div data-upload-wrap>
            <input
              type="file"
              id="mpdoc_{{ $docKey }}"
              name="documents[{{ $docKey }}]"
              accept="{{ $docMeta['accept'] }}"
              data-allowed-exts="{{ $docMeta['mimes'] }}"
              data-max-bytes="{{ \App\Services\Teachers\TeacherDocumentService::MAX_FILE_SIZE_BYTES }}"
              style="width:100%"
            >
            <div data-file-error style="color:var(--danger,#c62828);font-size:.78rem;margin-top:.35rem;display:none"></div>
          </div>
        </div>
      @endforeach
    </div>
  </div>

  <div class="card">
    <label for="mp_note">Note for Headmaster / Principal / Super Admin (optional)</label>
    <input id="mp_note" name="teacher_note" value="{{ old('teacher_note', $pendingRequest?->teacher_note ?? '') }}" placeholder="e.g. Added passport photo, updated qualification and present address" style="width:100%">

    <div style="margin-top:1rem;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem">
      <span class="mute" style="font-size:.84rem">Your changes will be reviewed by Headmaster, Principal, or Super Admin before becoming visible.</span>
      <button type="submit">{{ $pendingRequest ? 'Update Pending Approval Request' : 'Submit Profile Update for Approval' }}</button>
    </div>
  </div>
</form>

{{-- Request History --}}
@if ($history->isNotEmpty())
<div class="card">
  <h2>My Profile Update Request History</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>Submitted</th><th>Status</th><th>Reviewed By</th><th>Remarks</th></tr></thead>
      <tbody>
      @foreach ($history as $h)
        <tr>
          <td class="num">#{{ $h->id }}</td>
          <td class="num">{{ $h->created_at?->format('Y-m-d') }} {{ \App\Support\SchoolTime::fmt($h->created_at) }}</td>
          <td>
            <span class="tag {{ $h->status === 'approved' ? 'ok' : ($h->status === 'rejected' ? 'bad' : 'warn') }}">
              {{ ucfirst($h->status) }}
            </span>
          </td>
          <td>{{ $h->reviewer?->name ?? '-' }}</td>
          <td>{{ $h->review_remarks ?: ($h->teacher_note ?: '-') }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif

<script>
(function () {
  const sameCheck = document.getElementById('mpSameAddrCheck');
  const permWrap = document.getElementById('mpPermAddrWrap');
  function syncSame() {
    if (!sameCheck || !permWrap) return;
    if (sameCheck.checked) {
      document.querySelectorAll('[data-mpaddr-present]').forEach((src) => {
        const dst = document.querySelector('[data-mpaddr-perm="' + src.dataset.mpaddrPresent + '"]');
        if (dst) { dst.value = src.value; dst.readOnly = true; }
      });
      permWrap.style.opacity = '0.68';
    } else {
      document.querySelectorAll('[data-mpaddr-perm]').forEach((dst) => { dst.readOnly = false; });
      permWrap.style.opacity = '1';
    }
  }
  sameCheck?.addEventListener('change', syncSame);
  document.querySelectorAll('[data-mpaddr-present]').forEach((src) => {
    src.addEventListener('input', () => { if (sameCheck?.checked) syncSame(); });
  });
  syncSame();
})();
</script>
@endsection
