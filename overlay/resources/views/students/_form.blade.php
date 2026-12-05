@php
  /** @var ?\App\Models\Student $student */
  $isEdit = isset($student) && $student !== null;
  $wasDraft = $isEdit && $student->registration_status === 'draft';
  $enforceLock = $isEdit && ! $wasDraft;
  $curEnr = $currentEnrollment ?? ($isEdit ? $student->currentEnrollment() : null);
  $draftAcad = $isEdit ? ($student->draft_academic ?? []) : [];

  $en = fn (string $k): bool => ! empty($fieldConfig[$k]['enabled']);
  $req = fn (string $k): bool => ! empty($fieldConfig[$k]['enabled']) && ! empty($fieldConfig[$k]['mandatory']);
  $ro = fn (string $k): bool => $enforceLock && empty($fieldConfig[$k]['editable']);

  $val = function (string $field, $fallback = '') use ($student, $isEdit) {
      $old = old($field);
      if ($old !== null) {
          return $old;
      }
      if (! $isEdit) {
          return $fallback;
      }
      $v = data_get($student, $field);
      if ($v instanceof \Carbon\CarbonInterface) {
          return $v->toDateString();
      }
      return $v ?? $fallback;
  };

  $presAddr = old('present_address', $isEdit ? ($student->present_address ?? ['full_address' => $student->address]) : []);
  $permAddr = old('permanent_address', $isEdit ? ($student->permanent_address ?? []) : []);
  $sameAddr = (bool) old('permanent_same_as_present', $isEdit ? $student->permanent_same_as_present : false);

  $selYearId = (int) old('academic_year_id', $selectedYear?->id ?? ($curEnr?->academic_year_id ?? ($draftAcad['academic_year_id'] ?? 0)));
  $selSectionId = (int) old('section_id', $curEnr?->section_id ?? ($draftAcad['section_id'] ?? 0));
  $selRoll = old('roll_no', $curEnr?->roll_no ?? ($draftAcad['roll_no'] ?? ''));
  $selGroup = old('study_group_id', $curEnr?->study_group_id ?? ($draftAcad['study_group_id'] ?? ''));
  $selShift = old('shift', $curEnr?->shift ?? ($draftAcad['shift'] ?? ''));
  $selGuardianType = old('guardian_type', $isEdit ? ($student->guardian_type ?? 'father') : 'father');
@endphp

@if (! empty($previewMode))
<div class="inset-panel" style="margin-bottom:1rem;border:1px solid var(--accent);background:var(--accent-soft)">
  <strong>Preview Mode ({{ $selectedYear?->name ?? 'Selected Year' }})</strong> — You are previewing how the student registration form looks with the active field configuration for <strong>{{ $selectedYear?->name }}</strong>. Submissions in preview mode do not create database records.
</div>
@endif

<div class="card" style="padding:.85rem 1rem;margin-bottom:1rem">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.65rem">
    <div style="display:flex;align-items:center;gap:.55rem">
      <span class="eyebrow">Registration Wizard</span>
      <span class="tag num" id="wizardProgressBadge">Step 1 of 8</span>
    </div>
    <button type="button" class="sec sm" id="toggleAllStepsBtn">Show all sections at once</button>
  </div>
  <div id="wizardStepper" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(108px,1fr));gap:.4rem">
    @foreach ([
      1 => '1. Personal',
      2 => '2. Parents',
      3 => '3. Guardian',
      4 => '4. Academic',
      5 => '5. Address',
      6 => '6. Emergency',
      7 => '7. Documents',
      8 => '8. Review',
    ] as $stepNo => $stepLabel)
      <button type="button" class="sec sm" data-step-tab="{{ $stepNo }}" style="justify-content:flex-start;font-size:.8rem;padding:.42rem .65rem">
        {{ $stepLabel }}
      </button>
    @endforeach
  </div>
</div>

<form
  method="post"
  action="{{ $isEdit ? route('students.update', $student->uid) : route('students.store') }}"
  enctype="multipart/form-data"
  id="studentRegistrationForm"
  novalidate
>
  @csrf
  @if ($isEdit) @method('PUT') @endif
  @if (! empty($previewMode)) <input type="hidden" name="preview_mode" value="1"> @endif

  {{-- STEP 1: MODULE 1 - PERSONAL INFORMATION --}}
  <section class="card" data-wizard-step="1">
    <div class="card-header">
      <div>
        <span class="eyebrow">Module 1</span>
        <h2>Student Personal &amp; Blood Group Information</h2>
      </div>
    </div>

    <div class="row">
      <div>
        <label for="f_name">Student Full Name *</label>
        <input id="f_name" name="name" value="{{ $val('name') }}" required @readonly($ro('name')) data-review-label="Student Full Name" style="width:100%">
      </div>
      @if ($en('name_bn'))
      <div>
        <label for="f_name_bn">Name in Bengali {{ $req('name_bn') ? '*' : '(optional)' }}</label>
        <input id="f_name_bn" name="name_bn" value="{{ $val('name_bn') }}" @required($req('name_bn')) @readonly($ro('name_bn')) data-review-label="Name (Bengali)" style="width:100%">
      </div>
      @endif
    </div>

    <div class="row">
      @if ($en('birth_certificate_no'))
      <div>
        <label for="f_bcn">Student Birth Certificate Number {{ $req('birth_certificate_no') ? '*' : '' }}</label>
        <input id="f_bcn" name="birth_certificate_no" value="{{ $val('birth_certificate_no') }}" placeholder="17-digit Birth Registration No." @required($req('birth_certificate_no')) @readonly($ro('birth_certificate_no')) data-review-label="Birth Certificate No." style="width:100%">
      </div>
      @endif
      @if ($en('date_of_birth'))
      <div>
        <label for="f_dob">Student Date of Birth {{ $req('date_of_birth') ? '*' : '' }}</label>
        <input id="f_dob" type="date" name="date_of_birth" value="{{ $val('date_of_birth') }}" @required($req('date_of_birth')) @readonly($ro('date_of_birth')) data-review-label="Date of Birth" style="width:100%">
      </div>
      @endif
      @if ($en('gender'))
      <div>
        <label for="f_gender">Student Gender {{ $req('gender') ? '*' : '' }}</label>
        <select id="f_gender" name="gender" @required($req('gender')) @disabled($ro('gender')) data-review-label="Gender" style="width:100%">
          <option value="">Select gender</option>
          <option value="male" @selected($val('gender') === 'male')>Male</option>
          <option value="female" @selected($val('gender') === 'female')>Female</option>
        </select>
      </div>
      @endif
    </div>

    <div class="row">
      @if ($en('religion'))
      <div>
        <label for="f_religion">Religion {{ $req('religion') ? '*' : '' }}</label>
        <select id="f_religion" name="religion" @required($req('religion')) @disabled($ro('religion')) data-review-label="Religion" style="width:100%">
          <option value="">Select religion</option>
          <option value="Islam" @selected($val('religion') === 'Islam')>Islam</option>
          <option value="Hindu" @selected($val('religion') === 'Hindu')>Hindu</option>
        </select>
      </div>
      @endif
      @if ($en('blood_group'))
      <div>
        <label for="f_blood_group">Blood Group {{ $req('blood_group') ? '*' : '' }}</label>
        <select id="f_blood_group" name="blood_group" @required($req('blood_group')) @disabled($ro('blood_group')) data-review-label="Blood Group" style="width:100%">
          <option value="">Select blood group</option>
          @foreach (\App\Models\Student::BLOOD_GROUPS as $bg)
            <option value="{{ $bg }}" @selected($val('blood_group') === $bg)>{{ $bg }}</option>
          @endforeach
        </select>
      </div>
      @endif
      @if ($en('blood_hospital_name'))
      <div>
        <label for="f_blood_hosp">Blood Test Hospital / Diagnostic Center {{ $req('blood_hospital_name') ? '*' : '(optional)' }}</label>
        <input id="f_blood_hosp" name="blood_hospital_name" value="{{ $val('blood_hospital_name') }}" placeholder="e.g. Popular Diagnostic Centre" @required($req('blood_hospital_name')) @readonly($ro('blood_hospital_name')) data-review-label="Blood Test Center" style="width:100%">
      </div>
      @endif
      @if ($en('blood_test_date'))
      <div>
        <label for="f_blood_date">Blood Test Date {{ $req('blood_test_date') ? '*' : '(optional)' }}</label>
        <input id="f_blood_date" type="date" name="blood_test_date" value="{{ $val('blood_test_date') }}" @required($req('blood_test_date')) @readonly($ro('blood_test_date')) data-review-label="Blood Test Date" style="width:100%">
      </div>
      @endif
    </div>
  </section>

  {{-- STEP 2: MODULES 2 & 3 - FATHER'S & MOTHER'S INFORMATION --}}
  <section class="card" data-wizard-step="2">
    <div class="card-header">
      <div>
        <span class="eyebrow">Modules 2 &amp; 3</span>
        <h2>Father's &amp; Mother's Information</h2>
      </div>
    </div>

    <div class="inset-panel" style="margin-bottom:1rem">
      <h3 style="margin-bottom:.65rem">Father's Information</h3>
      <div class="row">
        @if ($en('father_name'))
        <div>
          <label for="f_father_name">Father's Full Name {{ $req('father_name') ? '*' : '' }}</label>
          <input id="f_father_name" name="father_name" value="{{ $val('father_name') }}" @required($req('father_name')) @readonly($ro('father_name')) data-review-label="Father's Name" style="width:100%">
        </div>
        @endif
        @if ($en('father_nid'))
        <div>
          <label for="f_father_nid">Father's NID Number {{ $req('father_nid') ? '*' : '' }}</label>
          <input id="f_father_nid" name="father_nid" value="{{ $val('father_nid') }}" @required($req('father_nid')) @readonly($ro('father_nid')) data-review-label="Father's NID" style="width:100%">
        </div>
        @endif
        @if ($en('father_dob'))
        <div>
          <label for="f_father_dob">Father's Date of Birth {{ $req('father_dob') ? '*' : '' }}</label>
          <input id="f_father_dob" type="date" name="father_dob" value="{{ $val('father_dob') }}" @required($req('father_dob')) @readonly($ro('father_dob')) style="width:100%">
        </div>
        @endif
      </div>
      <div class="row">
        @if ($en('father_mobile'))
        <div>
          <label for="f_father_mobile">Father's Mobile Number {{ $req('father_mobile') ? '*' : '' }}</label>
          <input id="f_father_mobile" name="father_mobile" value="{{ $val('father_mobile') }}" placeholder="01XXXXXXXXX" @required($req('father_mobile')) @readonly($ro('father_mobile')) data-review-label="Father's Mobile" style="width:100%">
        </div>
        @endif
        @if ($en('father_occupation'))
        <div>
          <label for="f_father_occ">Father's Occupation {{ $req('father_occupation') ? '*' : '' }}</label>
          <input id="f_father_occ" name="father_occupation" value="{{ $val('father_occupation') }}" @required($req('father_occupation')) @readonly($ro('father_occupation')) style="width:100%">
        </div>
        @endif
        @if ($en('father_email'))
        <div>
          <label for="f_father_email">Father's Email {{ $req('father_email') ? '*' : '(optional)' }}</label>
          <input id="f_father_email" type="email" name="father_email" value="{{ $val('father_email') }}" @required($req('father_email')) @readonly($ro('father_email')) style="width:100%">
        </div>
        @endif
      </div>
    </div>

    <div class="inset-panel">
      <h3 style="margin-bottom:.65rem">Mother's Information</h3>
      <div class="row">
        @if ($en('mother_name'))
        <div>
          <label for="f_mother_name">Mother's Full Name {{ $req('mother_name') ? '*' : '' }}</label>
          <input id="f_mother_name" name="mother_name" value="{{ $val('mother_name') }}" @required($req('mother_name')) @readonly($ro('mother_name')) data-review-label="Mother's Name" style="width:100%">
        </div>
        @endif
        @if ($en('mother_nid'))
        <div>
          <label for="f_mother_nid">Mother's NID Number {{ $req('mother_nid') ? '*' : '' }}</label>
          <input id="f_mother_nid" name="mother_nid" value="{{ $val('mother_nid') }}" @required($req('mother_nid')) @readonly($ro('mother_nid')) data-review-label="Mother's NID" style="width:100%">
        </div>
        @endif
        @if ($en('mother_dob'))
        <div>
          <label for="f_mother_dob">Mother's Date of Birth {{ $req('mother_dob') ? '*' : '' }}</label>
          <input id="f_mother_dob" type="date" name="mother_dob" value="{{ $val('mother_dob') }}" @required($req('mother_dob')) @readonly($ro('mother_dob')) style="width:100%">
        </div>
        @endif
      </div>
      <div class="row">
        @if ($en('mother_mobile'))
        <div>
          <label for="f_mother_mobile">Mother's Mobile Number {{ $req('mother_mobile') ? '*' : '' }}</label>
          <input id="f_mother_mobile" name="mother_mobile" value="{{ $val('mother_mobile') }}" placeholder="01XXXXXXXXX" @required($req('mother_mobile')) @readonly($ro('mother_mobile')) data-review-label="Mother's Mobile" style="width:100%">
        </div>
        @endif
        @if ($en('mother_occupation'))
        <div>
          <label for="f_mother_occ">Mother's Occupation {{ $req('mother_occupation') ? '*' : '' }}</label>
          <input id="f_mother_occ" name="mother_occupation" value="{{ $val('mother_occupation') }}" @required($req('mother_occupation')) @readonly($ro('mother_occupation')) style="width:100%">
        </div>
        @endif
        @if ($en('mother_email'))
        <div>
          <label for="f_mother_email">Mother's Email {{ $req('mother_email') ? '*' : '(optional)' }}</label>
          <input id="f_mother_email" type="email" name="mother_email" value="{{ $val('mother_email') }}" @required($req('mother_email')) @readonly($ro('mother_email')) style="width:100%">
        </div>
        @endif
      </div>
    </div>
  </section>

  {{-- STEP 3: MODULE 4 - DYNAMIC GUARDIAN INFORMATION --}}
  <section class="card" data-wizard-step="3">
    <div class="card-header">
      <div>
        <span class="eyebrow">Module 4</span>
        <h2>Guardian Information (Dynamic Auto-Fill)</h2>
      </div>
    </div>

    @if ($en('guardian_type'))
    <div class="row" style="margin-bottom:.85rem">
      <div>
        <label for="f_guardian_type">Primary Legal Guardian {{ $req('guardian_type') ? '*' : '' }}</label>
        <select id="f_guardian_type" name="guardian_type" @required($req('guardian_type')) @disabled($ro('guardian_type')) data-review-label="Guardian Type" style="width:100%">
          <option value="father" @selected($selGuardianType === 'father')>Father</option>
          <option value="mother" @selected($selGuardianType === 'mother')>Mother</option>
          <option value="others" @selected($selGuardianType === 'others')>Others</option>
        </select>
      </div>
      @if ($en('guardian_phone'))
      <div>
        <label for="f_guardian_phone">Guardian Mobile Number {{ $req('guardian_phone') ? '*' : '' }}</label>
        <input id="f_guardian_phone" name="guardian_phone" value="{{ $val('guardian_phone') }}" placeholder="Auto-filled for Father/Mother or enter manually" @required($req('guardian_phone')) @readonly($ro('guardian_phone')) data-review-label="Guardian Phone" style="width:100%">
      </div>
      @endif
    </div>

    <div id="guardianAutoPreview" class="inset-panel" style="margin-bottom:.75rem">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.45rem">
        <strong id="guardianAutoTitle">Auto-populated from Father's Information</strong>
        <span class="tag ok">Synced automatically</span>
      </div>
      <div class="grid grid-3" style="gap:.6rem;font-size:.88rem">
        <div><span class="mute">Full Name:</span> <strong id="gPrevName">-</strong></div>
        <div><span class="mute">NID Number:</span> <strong id="gPrevNid" class="num">-</strong></div>
        <div><span class="mute">Date of Birth:</span> <strong id="gPrevDob" class="num">-</strong></div>
        <div><span class="mute">Mobile Number:</span> <strong id="gPrevMobile" class="num">-</strong></div>
        <div><span class="mute">Occupation:</span> <strong id="gPrevOcc">-</strong></div>
      </div>
    </div>

    @if ($en('other_guardian_details'))
    <div id="otherGuardianSection" class="inset-panel" style="display:none">
      <h3 style="margin-bottom:.65rem">Other Guardian Details</h3>
      <div class="row">
        <div>
          <label for="f_guardian_name">Other Guardian Full Name {{ $req('other_guardian_details') ? '*' : '' }}</label>
          <input id="f_guardian_name" name="guardian_name" value="{{ $val('guardian_name') }}" @readonly($ro('other_guardian_details')) data-review-label="Other Guardian Name" style="width:100%">
        </div>
        <div>
          <label for="f_guardian_relation">Relationship with Student {{ $req('other_guardian_details') ? '*' : '' }}</label>
          <select id="f_guardian_relation" name="guardian_relation" @disabled($ro('other_guardian_details')) data-review-label="Guardian Relationship" style="width:100%">
            <option value="">Select relationship</option>
            @foreach (\App\Models\Student::OTHER_GUARDIAN_RELATIONS as $rel)
              <option value="{{ $rel }}" @selected($val('guardian_relation') === $rel)>{{ $rel }}</option>
            @endforeach
          </select>
        </div>
        <div id="customRelationWrap" style="display:none">
          <label for="f_guardian_rel_custom">Specify Custom Relationship *</label>
          <input id="f_guardian_rel_custom" name="guardian_relation_custom" value="{{ $val('guardian_relation_custom') }}" placeholder="e.g. Maternal Cousin" @readonly($ro('other_guardian_details')) style="width:100%">
        </div>
      </div>
      <div class="row">
        <div>
          <label for="f_guardian_nid">Guardian NID Number</label>
          <input id="f_guardian_nid" name="guardian_nid" value="{{ $val('guardian_nid') }}" @readonly($ro('other_guardian_details')) style="width:100%">
        </div>
        <div>
          <label for="f_guardian_dob">Guardian Date of Birth</label>
          <input id="f_guardian_dob" type="date" name="guardian_dob" value="{{ $val('guardian_dob') }}" @readonly($ro('other_guardian_details')) style="width:100%">
        </div>
        <div>
          <label for="f_guardian_occ">Guardian Occupation</label>
          <input id="f_guardian_occ" name="guardian_occupation" value="{{ $val('guardian_occupation') }}" @readonly($ro('other_guardian_details')) style="width:100%">
        </div>
      </div>
      <div class="row">
        <div>
          <label for="f_guardian_addr">Guardian Address</label>
          <input id="f_guardian_addr" name="guardian_address" value="{{ $val('guardian_address') }}" @readonly($ro('other_guardian_details')) style="width:100%">
        </div>
      </div>
    </div>
    @endif
    @elseif ($en('guardian_phone'))
    <div class="row">
      <div>
        <label for="f_guardian_phone_only">Guardian's Phone {{ $req('guardian_phone') ? '*' : '' }}</label>
        <input id="f_guardian_phone_only" name="guardian_phone" value="{{ $val('guardian_phone') }}" @required($req('guardian_phone')) style="width:100%">
      </div>
    </div>
    @endif
  </section>

  {{-- STEP 4: MODULE 6 - ACADEMIC INFORMATION --}}
  <section class="card" data-wizard-step="4">
    <div class="card-header">
      <div>
        <span class="eyebrow">Module 6</span>
        <h2>Academic &amp; Enrollment Information</h2>
      </div>
    </div>

    <div class="row">
      <div>
        <label for="f_academic_year">Academic Year *</label>
        <select
          id="f_academic_year"
          name="academic_year_id"
          required
          data-create-url="{{ ! $isEdit ? route('students.create') : '' }}"
          data-review-label="Academic Year"
          style="width:100%"
        >
          @foreach ($years as $y)
            <option value="{{ $y->id }}" @selected($selYearId === (int) $y->id)>{{ $y->name }}</option>
          @endforeach
        </select>
      </div>
      @if ($en('admission_no'))
      <div>
        <label for="f_admission_no">Admission Number {{ $req('admission_no') ? '*' : '' }}</label>
        <input id="f_admission_no" name="admission_no" value="{{ $val('admission_no') }}" placeholder="e.g. ADM-2026-001" @required($req('admission_no')) @readonly($ro('admission_no')) data-review-label="Admission Number" style="width:100%">
      </div>
      @endif
      @if ($en('registration_no'))
      <div>
        <label for="f_reg_no">Registration Number {{ $req('registration_no') ? '*' : '(optional)' }}</label>
        <input id="f_reg_no" name="registration_no" value="{{ $val('registration_no') }}" @required($req('registration_no')) @readonly($ro('registration_no')) data-review-label="Registration No." style="width:100%">
      </div>
      @endif
    </div>

    <div class="row">
      <div>
        <label for="f_section_id">Class / section *</label>
        <select id="f_section_id" name="section_id" required @disabled($ro('section_id')) data-review-label="Class / Section" style="width:100%">
          <option value="">Select class &amp; section</option>
          @foreach ($sections as $s)
            <option value="{{ $s->id }}" data-class-level="{{ $s->schoolClass->numeric_level }}" @selected($selSectionId === (int) $s->id)>{{ $s->label() }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label for="f_roll_no">Class Roll Number *</label>
        <input id="f_roll_no" type="number" min="1" name="roll_no" value="{{ $selRoll }}" required @readonly($ro('roll_no')) data-review-label="Class Roll" style="width:100%">
      </div>
      @if ($en('study_group_id'))
      <div>
        <label for="f_study_group">Group (Class 9-10 / where applicable) {{ $req('study_group_id') ? '*' : '' }}</label>
        <select id="f_study_group" name="study_group_id" @required($req('study_group_id')) @disabled($ro('study_group_id')) data-review-label="Study Group" style="width:100%">
          <option value="">None / General</option>
          @foreach ($groups as $g)
            <option value="{{ $g->id }}" @selected((string) $selGroup === (string) $g->id)>{{ $g->name }}</option>
          @endforeach
        </select>
      </div>
      @endif
      @if ($en('shift'))
      <div>
        <label for="f_shift">Shift {{ $req('shift') ? '*' : '(where applicable)' }}</label>
        <select id="f_shift" name="shift" @required($req('shift')) @disabled($ro('shift')) data-review-label="Shift" style="width:100%">
          <option value="">Default / Single Shift</option>
          <option value="Morning" @selected($selShift === 'Morning')>Morning</option>
          <option value="Day" @selected($selShift === 'Day')>Day</option>
        </select>
      </div>
      @endif
    </div>

    <div class="row">
      @if ($en('previous_school'))
      <div>
        <label for="f_prev_school">Previous School Name {{ $req('previous_school') ? '*' : '(optional)' }}</label>
        <input id="f_prev_school" name="previous_school" value="{{ $val('previous_school') }}" @required($req('previous_school')) @readonly($ro('previous_school')) data-review-label="Previous School" style="width:100%">
      </div>
      @endif
      @if ($en('previous_class'))
      <div>
        <label for="f_prev_class">Previous Class {{ $req('previous_class') ? '*' : '(optional)' }}</label>
        <input id="f_prev_class" name="previous_class" value="{{ $val('previous_class') }}" placeholder="e.g. Class 5" @required($req('previous_class')) @readonly($ro('previous_class')) data-review-label="Previous Class" style="width:100%">
      </div>
      @endif
      @if ($en('admitted_on'))
      <div>
        <label for="f_admitted_on">Admission Date {{ $req('admitted_on') ? '*' : '' }}</label>
        <input id="f_admitted_on" type="date" name="admitted_on" value="{{ $val('admitted_on', today()->toDateString()) }}" @required($req('admitted_on')) @readonly($ro('admitted_on')) data-review-label="Admission Date" style="width:100%">
      </div>
      @endif
      @if ($en('student_status'))
      <div>
        <label for="f_status">Student Status {{ $req('student_status') ? '*' : '' }}</label>
        <select id="f_status" name="status" @required($req('student_status')) @disabled($ro('student_status')) data-review-label="Student Status" style="width:100%">
          @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'transferred' => 'Transferred', 'graduated' => 'Graduated'] as $stVal => $stLabel)
            <option value="{{ $stVal }}" @selected($val('status', 'active') === $stVal)>{{ $stLabel }}</option>
          @endforeach
        </select>
      </div>
      @endif
    </div>

    <div class="inset-panel" style="margin-top:.85rem">
      <div class="grid grid-2">
        <div>
          <label for="f_student_type">Student Admission Type</label>
          <select id="f_student_type" name="student_type" data-review-label="Student Type" style="width:100%">
            @foreach (\App\Models\Student::STUDENT_TYPES as $stKey => $stLabel)
              <option value="{{ $stKey }}" @selected($val('student_type', 'new') === $stKey)>{{ $stLabel }}</option>
            @endforeach
          </select>
          <p class="mute" style="font-size:.78rem;margin-top:.25rem">Old students skip Session/Admission fees; monthly billing applies from software live date.</p>
        </div>
        <div id="oldStudentSessionWrap" style="{{ $val('student_type', 'new') === 'old' ? '' : 'display:none' }}">
          <label for="f_session_fee_status">Session Fee Status (Old Student)</label>
          <select id="f_session_fee_status" name="session_fee_status" style="width:100%">
            <option value="paid_before_live" @selected($val('session_fee_status', 'paid_before_live') === 'paid_before_live')>Already Paid (Before Software Launch)</option>
            <option value="exempt" @selected($val('session_fee_status') === 'exempt')>Not Applicable (Old Student)</option>
          </select>
        </div>
      </div>

      <div id="oldStudentDueWrap" style="margin-top:.75rem;{{ $val('student_type', 'new') === 'old' ? '' : 'display:none' }}">
        <div style="font-weight:600;margin-bottom:.35rem">Previous / Opening Tuition Due (Optional — goes to Accountant &rarr; Head Sir)</div>
        <div class="grid grid-3">
          <div>
            <label for="f_opening_due_months">Due Months (e.g. 2 or 3)</label>
            <input id="f_opening_due_months" type="number" min="0" max="60" name="opening_due_months" value="{{ old('opening_due_months', 0) }}" style="width:100%">
          </div>
          <div>
            <label for="f_opening_due_amount">Estimated Due Amount (৳)</label>
            <input id="f_opening_due_amount" type="number" min="0" step="0.01" name="opening_due_amount" value="{{ old('opening_due_amount', '') }}" placeholder="0.00" style="width:100%">
          </div>
          <div>
            <label for="f_opening_due_note">Due Note / Remarks</label>
            <input id="f_opening_due_note" name="opening_due_note" value="{{ old('opening_due_note', '') }}" placeholder="e.g. 2 months unpaid before Jan 1" style="width:100%">
          </div>
        </div>
      </div>
    </div>

    @if (! $isEdit || $wasDraft)
      @can('fees.invoice')
      <div id="newStudentFeeChargeWrap" class="inset-panel" style="margin-top:.85rem;{{ $val('student_type', 'new') === 'old' ? 'display:none' : '' }}">
        <label class="check-label">
          <input type="checkbox" name="charge_fees" value="1" @checked(old('charge_fees', '1') == '1')>
          <span>Create the admission fee and session charge invoices now (amounts come from the <a href="{{ route('fees.structure') }}">fee structure</a>)</span>
        </label>
      </div>
      @endcan
    @endif
    <script>
      (function () {
        const typeEl = document.getElementById('f_student_type');
        const sesWrap = document.getElementById('oldStudentSessionWrap');
        const dueWrap = document.getElementById('oldStudentDueWrap');
        const newWrap = document.getElementById('newStudentFeeChargeWrap');
        function syncStudentType() {
          if (!typeEl) return;
          const isOld = typeEl.value === 'old';
          if (sesWrap) sesWrap.style.display = isOld ? '' : 'none';
          if (dueWrap) dueWrap.style.display = isOld ? '' : 'none';
          if (newWrap) newWrap.style.display = isOld ? 'none' : '';
        }
        typeEl?.addEventListener('change', syncStudentType);
        syncStudentType();
      })();
    </script>
  </section>

  {{-- STEP 5: MODULE 7 - ADDRESS INFORMATION --}}
  <section class="card" data-wizard-step="5">
    <div class="card-header">
      <div>
        <span class="eyebrow">Module 7</span>
        <h2>Present &amp; Permanent Address</h2>
      </div>
    </div>

    @if ($en('present_address'))
    <div class="inset-panel" style="margin-bottom:1rem">
      <h3 style="margin-bottom:.65rem">Present Address {{ $req('present_address') ? '*' : '' }}</h3>
      <div class="row">
        <div><label>Division</label><input name="present_address[division]" value="{{ $presAddr['division'] ?? '' }}" data-addr-present="division" @readonly($ro('present_address')) style="width:100%"></div>
        <div><label>District {{ $req('present_address') ? '*' : '' }}</label><input name="present_address[district]" value="{{ $presAddr['district'] ?? '' }}" data-addr-present="district" @required($req('present_address')) @readonly($ro('present_address')) data-review-label="Present District" style="width:100%"></div>
        <div><label>Upazila / Thana</label><input name="present_address[upazila]" value="{{ $presAddr['upazila'] ?? '' }}" data-addr-present="upazila" @readonly($ro('present_address')) style="width:100%"></div>
      </div>
      <div class="row">
        <div><label>Post Office</label><input name="present_address[post_office]" value="{{ $presAddr['post_office'] ?? '' }}" data-addr-present="post_office" @readonly($ro('present_address')) style="width:100%"></div>
        <div><label>Village / Area</label><input name="present_address[village]" value="{{ $presAddr['village'] ?? '' }}" data-addr-present="village" @readonly($ro('present_address')) style="width:100%"></div>
        <div><label>Postal Code</label><input name="present_address[postal_code]" value="{{ $presAddr['postal_code'] ?? '' }}" data-addr-present="postal_code" @readonly($ro('present_address')) style="width:100%"></div>
      </div>
      <div class="row">
        <div><label>Full Present Address (House / Road / Landmark)</label><input name="present_address[full_address]" value="{{ $presAddr['full_address'] ?? '' }}" data-addr-present="full_address" @readonly($ro('present_address')) data-review-label="Present Address" style="width:100%"></div>
      </div>
    </div>
    @endif

    @if ($en('permanent_address'))
    <div class="inset-panel">
      <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.65rem;margin-bottom:.65rem">
        <h3 style="margin:0">Permanent Address {{ $req('permanent_address') ? '*' : '' }}</h3>
        <label class="check-label">
          <input type="checkbox" id="sameAddressCheck" name="permanent_same_as_present" value="1" @checked($sameAddr) @disabled($ro('permanent_address'))>
          <span><strong>Permanent Address Same as Present Address</strong></span>
        </label>
      </div>
      <div id="permanentAddressFields">
        <div class="row">
          <div><label>Division</label><input name="permanent_address[division]" value="{{ $permAddr['division'] ?? '' }}" data-addr-perm="division" @readonly($ro('permanent_address')) style="width:100%"></div>
          <div><label>District</label><input name="permanent_address[district]" value="{{ $permAddr['district'] ?? '' }}" data-addr-perm="district" @readonly($ro('permanent_address')) style="width:100%"></div>
          <div><label>Upazila / Thana</label><input name="permanent_address[upazila]" value="{{ $permAddr['upazila'] ?? '' }}" data-addr-perm="upazila" @readonly($ro('permanent_address')) style="width:100%"></div>
        </div>
        <div class="row">
          <div><label>Post Office</label><input name="permanent_address[post_office]" value="{{ $permAddr['post_office'] ?? '' }}" data-addr-perm="post_office" @readonly($ro('permanent_address')) style="width:100%"></div>
          <div><label>Village / Area</label><input name="permanent_address[village]" value="{{ $permAddr['village'] ?? '' }}" data-addr-perm="village" @readonly($ro('permanent_address')) style="width:100%"></div>
          <div><label>Postal Code</label><input name="permanent_address[postal_code]" value="{{ $permAddr['postal_code'] ?? '' }}" data-addr-perm="postal_code" @readonly($ro('permanent_address')) style="width:100%"></div>
        </div>
        <div class="row">
          <div><label>Full Permanent Address</label><input name="permanent_address[full_address]" value="{{ $permAddr['full_address'] ?? '' }}" data-addr-perm="full_address" @readonly($ro('permanent_address')) style="width:100%"></div>
        </div>
      </div>
    </div>
    @endif
  </section>

  {{-- STEP 6: MODULE 8 - EMERGENCY CONTACT INFORMATION --}}
  <section class="card" data-wizard-step="6">
    <div class="card-header">
      <div>
        <span class="eyebrow">Module 8</span>
        <h2>Emergency Contact Information</h2>
      </div>
    </div>

    <div class="row">
      @if ($en('emergency_contact_name'))
      <div>
        <label for="f_em_name">Contact Person Name {{ $req('emergency_contact_name') ? '*' : '' }}</label>
        <input id="f_em_name" name="emergency_contact_name" value="{{ $val('emergency_contact_name') }}" @required($req('emergency_contact_name')) @readonly($ro('emergency_contact_name')) data-review-label="Emergency Contact" style="width:100%">
      </div>
      @endif
      @if ($en('emergency_contact_relation'))
      <div>
        <label for="f_em_rel">Relationship with Student {{ $req('emergency_contact_relation') ? '*' : '' }}</label>
        <input id="f_em_rel" name="emergency_contact_relation" value="{{ $val('emergency_contact_relation') }}" placeholder="e.g. Father / Uncle" @required($req('emergency_contact_relation')) @readonly($ro('emergency_contact_relation')) style="width:100%">
      </div>
      @endif
      @if ($en('emergency_contact_mobile'))
      <div>
        <label for="f_em_mob">Emergency Mobile Number {{ $req('emergency_contact_mobile') ? '*' : '' }}</label>
        <input id="f_em_mob" name="emergency_contact_mobile" value="{{ $val('emergency_contact_mobile') }}" @required($req('emergency_contact_mobile')) @readonly($ro('emergency_contact_mobile')) data-review-label="Emergency Mobile" style="width:100%">
      </div>
      @endif
      @if ($en('emergency_contact_alt_mobile'))
      <div>
        <label for="f_em_alt">Alternative Mobile Number {{ $req('emergency_contact_alt_mobile') ? '*' : '(optional)' }}</label>
        <input id="f_em_alt" name="emergency_contact_alt_mobile" value="{{ $val('emergency_contact_alt_mobile') }}" @required($req('emergency_contact_alt_mobile')) @readonly($ro('emergency_contact_alt_mobile')) style="width:100%">
      </div>
      @endif
    </div>
  </section>

  {{-- STEP 7: MODULE 5 - DOCUMENT ATTACHMENTS --}}
  <section class="card" data-wizard-step="7">
    <div class="card-header">
      <div>
        <span class="eyebrow">Module 5</span>
        <h2>Document Attachments &amp; Verification Scans</h2>
        <p class="mute" style="margin-top:.15rem">Stored privately outside public web root. Allowed: JPG, JPEG, PNG (Passport Photo) and JPG, JPEG, PNG, PDF (Documents), max 5 MB per file.</p>
      </div>
    </div>

    <div class="grid grid-2">
      @foreach ($docTypes as $docKey => $docMeta)
        @php
          $cfgKey = 'doc_' . $docKey;
          $existingDoc = $existingDocs->get($docKey);
          $onlyOthers = ! empty($docMeta['only_others']);
        @endphp
        @if ($en($cfgKey))
        <div
          class="inset-panel"
          data-doc-slot="{{ $docKey }}"
          @if ($onlyOthers) data-only-others="1" style="{{ $selGuardianType === 'others' ? '' : 'display:none' }}" @endif
        >
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;margin-bottom:.45rem">
            <label for="doc_{{ $docKey }}" style="margin:0;font-weight:600;color:var(--text)">
              {{ $docMeta['label'] }} {{ $req($cfgKey) && ! $existingDoc ? '*' : '' }}
            </label>
            <span class="mute" style="font-size:.75rem">{{ strtoupper(str_replace(',', ', ', $docMeta['mimes'])) }} · Max {{ \App\Services\Students\StudentDocumentService::MAX_FILE_SIZE_MB }} MB</span>
          </div>

          @if ($existingDoc)
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.45rem .6rem;background:var(--surface);border-radius:8px;margin-bottom:.5rem">
              <div style="font-size:.82rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <span class="tag {{ $existingDoc->verification_status === 'approved' ? 'ok' : ($existingDoc->verification_status === 'rejected' ? 'bad' : 'warn') }}">{{ $existingDoc->verification_status }}</span>
                <a href="{{ route('students.documents.show', [$student->uid, $existingDoc->id]) }}" target="_blank">{{ $existingDoc->original_name }}</a>
              </div>
              <label class="check-label" style="font-size:.78rem;color:var(--danger)">
                <input type="checkbox" name="remove_documents[]" value="{{ $docKey }}">
                <span>Remove</span>
              </label>
            </div>
          @endif

          <div data-upload-wrap>
            <input
              type="file"
              id="doc_{{ $docKey }}"
              name="documents[{{ $docKey }}]"
              accept="{{ $docMeta['accept'] }}"
              data-doc-input="{{ $docKey }}"
              data-allowed-exts="{{ $docMeta['mimes'] }}"
              data-max-bytes="{{ \App\Services\Students\StudentDocumentService::MAX_FILE_SIZE_BYTES }}"
              @disabled($ro($cfgKey))
              style="width:100%"
            >
            <div data-file-error style="color:var(--danger,#c62828);font-size:.78rem;margin-top:.35rem;display:none"></div>
          </div>
          <div data-doc-preview="{{ $docKey }}" style="display:none;margin-top:.55rem;align-items:center;justify-content:space-between;gap:.6rem;padding:.45rem .6rem;background:var(--surface);border-radius:8px">
            <div style="display:flex;align-items:center;gap:.55rem;min-width:0">
              <img data-doc-img alt="Preview" style="display:none;width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--border)">
              <span data-doc-name class="mute" style="font-size:.82rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
            </div>
            <button type="button" class="ghost sm" data-doc-clear="{{ $docKey }}">Clear</button>
          </div>
        </div>
        @endif
      @endforeach
    </div>
  </section>

  {{-- STEP 8: MODULE 10 - REVIEW & SUBMIT --}}
  <section class="card" data-wizard-step="8">
    <div class="card-header">
      <div>
        <span class="eyebrow">Step 8</span>
        <h2>Review Summary Before Submission</h2>
        <p class="mute" style="margin-top:.15rem">Verify student, parent, guardian, academic, address, and uploaded document details below before submitting.</p>
      </div>
    </div>

    <div id="liveReviewGrid" class="grid grid-3" style="margin-bottom:1rem"></div>

    <div class="inset-panel" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
      <div class="mute" style="font-size:.88rem">
        @if (! $isEdit || $wasDraft)
          You can <strong>Save as Draft</strong> to complete later, or <strong>Submit Registration</strong> now.
        @else
          Saving updates the student record and logs an audit trail entry.
        @endif
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:.55rem">
        @if (! $isEdit || $wasDraft)
          <button type="submit" name="save_draft" value="1" class="sec" formnovalidate>Save as Draft</button>
        @endif
        <button type="submit" id="finalSubmitBtn">
          {{ $isEdit && ! $wasDraft ? 'Save Changes' : 'Save & Submit Registration' }}
        </button>
      </div>
    </div>
  </section>

  {{-- WIZARD STEP FOOTER CONTROLS --}}
  <div class="card" id="wizardFooterNav" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.65rem">
    <button type="button" class="sec" id="prevStepBtn">&larr; Previous step</button>
    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
      @if (! $isEdit || $wasDraft)
        <button type="submit" name="save_draft" value="1" class="sec" formnovalidate>Save as Draft</button>
      @endif
      <button type="button" id="nextStepBtn">Next step &rarr;</button>
    </div>
  </div>
</form>

<script>
(function () {
  const form = document.getElementById('studentRegistrationForm');
  if (!form) return;

  // 1. Multi-step wizard navigation (with error jump & "Show all" toggle)
  const sections = Array.from(form.querySelectorAll('[data-wizard-step]'));
  const tabs = Array.from(document.querySelectorAll('[data-step-tab]'));
  const badge = document.getElementById('wizardProgressBadge');
  const prevBtn = document.getElementById('prevStepBtn');
  const nextBtn = document.getElementById('nextStepBtn');
  const footerNav = document.getElementById('wizardFooterNav');
  const toggleAllBtn = document.getElementById('toggleAllStepsBtn');
  let currentStep = 1;
  let showAll = false;

  function renderWizard() {
    if (showAll) {
      sections.forEach((s) => { s.style.display = ''; });
      if (footerNav) footerNav.style.display = 'none';
      if (badge) badge.textContent = 'All 8 sections visible';
      toggleAllBtn.textContent = 'Use step-by-step wizard';
      buildReviewSummary();
      return;
    }
    sections.forEach((s) => {
      s.style.display = Number(s.dataset.wizardStep) === currentStep ? '' : 'none';
    });
    tabs.forEach((t) => {
      const active = Number(t.dataset.stepTab) === currentStep;
      t.style.background = active ? 'var(--accent)' : '';
      t.style.color = active ? '#fff' : '';
    });
    if (badge) badge.textContent = 'Step ' + currentStep + ' of ' + sections.length;
    if (footerNav) footerNav.style.display = 'flex';
    if (prevBtn) prevBtn.disabled = currentStep <= 1;
    if (nextBtn) nextBtn.style.display = currentStep >= sections.length ? 'none' : '';
    toggleAllBtn.textContent = 'Show all sections at once';
    if (currentStep === 8) buildReviewSummary();
  }

  tabs.forEach((t) => {
    t.addEventListener('click', () => {
      showAll = false;
      currentStep = Number(t.dataset.stepTab);
      renderWizard();
    });
  });
  prevBtn?.addEventListener('click', () => { if (currentStep > 1) { currentStep--; renderWizard(); window.scrollTo({top: 0, behavior: 'smooth'}); } });
  nextBtn?.addEventListener('click', () => { if (currentStep < sections.length) { currentStep++; renderWizard(); window.scrollTo({top: 0, behavior: 'smooth'}); } });
  toggleAllBtn?.addEventListener('click', () => { showAll = !showAll; renderWizard(); });

  // 2. Dynamic Guardian Auto-Fill (Father / Mother / Others)
  const gType = document.getElementById('f_guardian_type');
  const gPhone = document.getElementById('f_guardian_phone');
  const autoBox = document.getElementById('guardianAutoPreview');
  const autoTitle = document.getElementById('guardianAutoTitle');
  const otherBox = document.getElementById('otherGuardianSection');
  const gRelation = document.getElementById('f_guardian_relation');
  const customRelWrap = document.getElementById('customRelationWrap');

  function valOf(id) {
    const el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }

  function syncGuardianUI() {
    if (!gType) return;
    const mode = gType.value;
    const otherSlots = document.querySelectorAll('[data-only-others="1"]');

    if (mode === 'father' || mode === 'mother') {
      const p = mode === 'father' ? 'father' : 'mother';
      const label = mode === 'father' ? "Father's" : "Mother's";
      if (autoBox) autoBox.style.display = '';
      if (otherBox) otherBox.style.display = 'none';
      otherSlots.forEach((el) => { el.style.display = 'none'; });

      if (autoTitle) autoTitle.textContent = 'Auto-populated from ' + label + ' Information';
      const name = valOf('f_' + p + '_name') || '-';
      const nid = valOf('f_' + p + '_nid') || '-';
      const dob = valOf('f_' + p + '_dob') || '-';
      const mob = valOf('f_' + p + '_mobile') || '';
      const occ = valOf('f_' + p + '_occ') || '-';

      const setTxt = (id, v) => { const n = document.getElementById(id); if (n) n.textContent = v; };
      setTxt('gPrevName', name);
      setTxt('gPrevNid', nid);
      setTxt('gPrevDob', dob);
      setTxt('gPrevMobile', mob || '-');
      setTxt('gPrevOcc', occ);

      if (gPhone && mob) {
        gPhone.value = mob;
      }
    } else if (mode === 'others') {
      if (autoBox) autoBox.style.display = 'none';
      if (otherBox) otherBox.style.display = '';
      otherSlots.forEach((el) => { el.style.display = ''; });
    }

    if (customRelWrap && gRelation) {
      customRelWrap.style.display = (mode === 'others' && gRelation.value === 'Other') ? '' : 'none';
    }
  }

  ['f_guardian_type', 'f_guardian_relation', 'f_father_name', 'f_father_nid', 'f_father_dob', 'f_father_mobile', 'f_father_occ', 'f_mother_name', 'f_mother_nid', 'f_mother_dob', 'f_mother_mobile', 'f_mother_occ'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', syncGuardianUI);
      el.addEventListener('change', syncGuardianUI);
    }
  });

  // 3. Permanent Address Same as Present Address Auto-Copy
  const sameCheck = document.getElementById('sameAddressCheck');
  const permWrap = document.getElementById('permanentAddressFields');
  function syncSameAddress() {
    if (!sameCheck || !permWrap) return;
    if (sameCheck.checked) {
      document.querySelectorAll('[data-addr-present]').forEach((src) => {
        const key = src.dataset.addrPresent;
        const dst = document.querySelector('[data-addr-perm="' + key + '"]');
        if (dst) {
          dst.value = src.value;
          dst.readOnly = true;
        }
      });
      permWrap.style.opacity = '0.68';
    } else {
      document.querySelectorAll('[data-addr-perm]').forEach((dst) => { dst.readOnly = false; });
      permWrap.style.opacity = '1';
    }
  }
  sameCheck?.addEventListener('change', syncSameAddress);
  document.querySelectorAll('[data-addr-present]').forEach((src) => {
    src.addEventListener('input', () => { if (sameCheck?.checked) syncSameAddress(); });
  });

  // 4. Client-side File Preview & Clear before Submit
  document.querySelectorAll('[data-doc-input]').forEach((input) => {
    const key = input.dataset.docInput;
    const box = document.querySelector('[data-doc-preview="' + key + '"]');
    const img = box?.querySelector('[data-doc-img]');
    const nameEl = box?.querySelector('[data-doc-name]');
    const clearBtn = box?.querySelector('[data-doc-clear]');

    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (!file || !box) {
        if (box) box.style.display = 'none';
        return;
      }
      box.style.display = 'flex';
      if (nameEl) nameEl.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
      if (img) {
        if (file.type.startsWith('image/')) {
          img.src = URL.createObjectURL(file);
          img.style.display = 'block';
        } else {
          img.style.display = 'none';
        }
      }
    });

    clearBtn?.addEventListener('click', () => {
      input.value = '';
      if (box) box.style.display = 'none';
    });
  });

  // 5. Academic Year change -> reload field config cleanly on new admission when untouched
  const yearSelect = document.getElementById('f_academic_year');
  let formTouched = false;
  form.addEventListener('input', (e) => {
    if (e.target !== yearSelect) formTouched = true;
  });
  yearSelect?.addEventListener('change', () => {
    const baseUrl = yearSelect.dataset.createUrl;
    if (baseUrl && !formTouched) {
      const url = new URL(baseUrl, window.location.origin);
      url.searchParams.set('year_id', yearSelect.value);
      if (new URLSearchParams(window.location.search).get('preview') === '1') {
        url.searchParams.set('preview', '1');
      }
      window.location.href = url.toString();
    }
  });

  // 6. Live Review Summary Builder
  function buildReviewSummary() {
    const grid = document.getElementById('liveReviewGrid');
    if (!grid) return;
    const items = [];
    form.querySelectorAll('[data-review-label]').forEach((el) => {
      if (el.closest('[style*="display: none"]') && el.closest('#otherGuardianSection')) return;
      let val = '';
      if (el.tagName === 'SELECT') {
        val = el.options[el.selectedIndex]?.text || '';
        if (el.value === '') val = '-';
      } else {
        val = el.value?.trim() || '-';
      }
      items.push({ label: el.dataset.reviewLabel, value: val });
    });
    const uploadedCount = Array.from(form.querySelectorAll('[data-doc-input]')).filter((i) => i.files && i.files.length > 0).length;
    items.push({ label: 'New Files Selected', value: uploadedCount + ' file(s)' });

    grid.innerHTML = items.map((it) => (
      '<div class="inset-panel" style="padding:.6rem .75rem">' +
      '<div class="mute" style="font-size:.76rem">' + it.label.replace(/</g, '&lt;') + '</div>' +
      '<div style="font-weight:600;margin-top:.12rem">' + it.value.replace(/</g, '&lt;') + '</div>' +
      '</div>'
    )).join('');
  }

  // Jump to first invalid field across steps on final submit
  document.getElementById('finalSubmitBtn')?.addEventListener('click', (e) => {
    const invalid = Array.from(form.querySelectorAll('input, select, textarea')).find((el) => !el.checkValidity());
    if (invalid) {
      const stepSec = invalid.closest('[data-wizard-step]');
      if (stepSec && !showAll) {
        currentStep = Number(stepSec.dataset.wizardStep);
        renderWizard();
      }
      setTimeout(() => invalid.reportValidity(), 30);
      e.preventDefault();
    }
  });

  syncGuardianUI();
  syncSameAddress();
  @if ($errors->any())
    showAll = true;
  @endif
  renderWizard();
})();
</script>
