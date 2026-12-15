@php
  $isEdit = isset($teacher) && $teacher !== null;
  $val = function (string $field, $fallback = '') use ($teacher, $isEdit) {
      $old = old($field);
      if ($old !== null) {
          return $old;
      }
      if (! $isEdit) {
          return $fallback;
      }
      $v = data_get($teacher, $field);
      if ($v instanceof \Carbon\CarbonInterface) {
          return $v->toDateString();
      }
      return $v ?? $fallback;
  };
  $presAddr = old('present_address', $isEdit ? ($teacher->present_address ?? []) : []);
  $permAddr = old('permanent_address', $isEdit ? ($teacher->permanent_address ?? []) : []);
  $sameAddr = (bool) old('permanent_same_as_present', $isEdit ? $teacher->permanent_same_as_present : false);
@endphp

<form
  method="post"
  action="{{ $isEdit ? route('teachers.update', $teacher->uid) : route('teachers.store') }}"
  enctype="multipart/form-data"
  id="teacherForm"
>
  @csrf
  @if ($isEdit) @method('PUT') @endif

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Account &amp; Role</span>
        <h2>Staff Employment, Role &amp; Login Details</h2>
      </div>
    </div>
    <div class="row">
      <div>
        <label for="t_name">Full Name *</label>
        <input id="t_name" name="name" value="{{ old('name', $isEdit ? ($teacher->user->name ?? '') : '') }}" required style="width:100%">
      </div>
      <div>
        <label for="t_name_bn">Name in Bengali (optional)</label>
        <input id="t_name_bn" name="name_bn" value="{{ $val('name_bn') }}" style="width:100%">
      </div>
      <div>
        <label for="t_email">Email {{ $isEdit ? '*' : '(optional — auto-created if blank)' }}</label>
        <input id="t_email" type="email" name="email" value="{{ old('email', $isEdit ? ($teacher->user->email ?? '') : '') }}" {{ $isEdit ? 'required' : '' }} placeholder="teacher@school.com" style="width:100%">
      </div>
      <div>
        <label for="t_password">{{ $isEdit ? 'Set New Password (leave blank to keep)' : 'Initial Password (optional — defaults to Mobile No. or 12345678)' }}</label>
        <input id="t_password" type="text" name="password" placeholder="{{ $isEdit ? '8+ chars to change password' : 'Blank = Mobile No. (or 12345678)' }}" autocomplete="new-password" style="width:100%">
      </div>
    </div>

    @php($curRole = old('role', $isEdit ? $teacher->primaryRoleName() : 'teacher'))
    <div class="row" style="margin-top:.5rem">
      <div>
        <label for="t_emp_no">Employee No. *</label>
        <input id="t_emp_no" name="employee_no" value="{{ $val('employee_no') }}" required style="width:100%">
      </div>
      @if (! $isEdit && isset($roleOptions))
      <div>
        <label for="t_role">Staff Role *</label>
        <select id="t_role" name="role" style="width:100%">
          <optgroup label="Teaching Staff">
            @foreach ($roleOptions['teaching'] as $rKey => $rLabel)
              <option value="{{ $rKey }}" @selected($curRole === $rKey)>{{ $rLabel }}</option>
            @endforeach
          </optgroup>
          <optgroup label="General / Support Staff">
            @foreach ($roleOptions['general'] as $rKey => $rLabel)
              <option value="{{ $rKey }}" @selected($curRole === $rKey)>{{ $rLabel }}</option>
            @endforeach
          </optgroup>
        </select>
      </div>
      @endif
      <div>
        <label for="t_designation">Designation</label>
        <input id="t_designation" name="designation" value="{{ $val('designation') }}" placeholder="e.g. Assistant Teacher / Peon" style="width:100%">
      </div>
      <div>
        <label for="t_phone">Mobile Number</label>
        <input id="t_phone" name="phone" value="{{ $val('phone') }}" placeholder="01XXXXXXXXX" style="width:100%">
      </div>
      <div>
        <label for="t_telegram_chat_id">Telegram Chat ID (ব্যক্তিগত ইন/আউট মেসেজ)</label>
        <input id="t_telegram_chat_id" name="telegram_chat_id" value="{{ $val('telegram_chat_id') }}" placeholder="e.g. 123456789 (optional)" style="width:100%">
      </div>
      <div>
        <label for="t_joined">Joined On</label>
        <input id="t_joined" type="date" name="joined_on" value="{{ $val('joined_on') }}" style="width:100%">
      </div>
    </div>

    {{-- TEACHING SPECIALIST & CLASS TEACHER FIELDS --}}
    <div id="teachingSpecialistWrap" class="inset-panel" style="margin-top:.85rem;{{ in_array($curRole, ['teacher', 'head_teacher'], true) ? '' : 'display:none' }}">
      <div style="font-weight:600;margin-bottom:.4rem">Teaching Specialization &amp; Class Teacher Assignment</div>
      <div class="grid grid-3">
        <div>
          <label for="t_primary_subject">Main / Specialist Subject (e.g. Math, English)</label>
          <select id="t_primary_subject" name="primary_subject_id" style="width:100%">
            <option value="">-- Select Main Subject --</option>
            @foreach ($subjects ?? [] as $sub)
              <option value="{{ $sub->id }}" @selected((int) $val('primary_subject_id', 0) === (int) $sub->id)>{{ $sub->name }}{{ $sub->code ? " ({$sub->code})" : '' }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="t_spec_note">Specialist Title / Note (optional)</label>
          <input id="t_spec_note" name="specialist_note" value="{{ $val('specialist_note') }}" placeholder="e.g. Mathematics Specialist" style="width:100%">
        </div>
        <div>
          <label for="t_class_sec">Dedicated Class Teacher of Section (optional)</label>
          @php($curHeadSecId = $isEdit ? ($teacher->sectionsHeaded->first()?->id ?? 0) : 0)
          <select id="t_class_sec" name="class_teacher_section_id" style="width:100%">
            <option value="">-- Not a Class Teacher / Assign Later --</option>
            @foreach ($sections ?? [] as $sec)
              <option value="{{ $sec->id }}" @selected((int) old('class_teacher_section_id', $curHeadSecId) === (int) $sec->id)>{{ $sec->label() }}</option>
            @endforeach
          </select>
        </div>
      </div>
      <p class="mute" style="font-size:.78rem;margin-top:.35rem">After saving, you can assign which specific classes take their specialist subject and which classes take any other subject on their profile page.</p>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Identity &amp; Personal</span>
        <h2>NID, Birth Certificate &amp; Personal Information</h2>
      </div>
    </div>

    <div class="row">
      <div>
        <label for="t_nid">NID Card Number</label>
        <input id="t_nid" name="nid_no" value="{{ $val('nid_no') }}" placeholder="10 or 17-digit National ID" style="width:100%">
      </div>
      <div>
        <label for="t_bcn">Birth Certificate Number</label>
        <input id="t_bcn" name="birth_certificate_no" value="{{ $val('birth_certificate_no') }}" placeholder="17-digit Birth Registration No." style="width:100%">
      </div>
      <div>
        <label for="t_dob">Date of Birth</label>
        <input id="t_dob" type="date" name="date_of_birth" value="{{ $val('date_of_birth') }}" style="width:100%">
      </div>
      <div>
        <label for="t_gender">Gender</label>
        <select id="t_gender" name="gender" style="width:100%">
          <option value="">Select</option>
          <option value="male" @selected($val('gender') === 'male')>Male</option>
          <option value="female" @selected($val('gender') === 'female')>Female</option>
        </select>
      </div>
    </div>

    <div class="row" style="margin-top:.5rem">
      <div>
        <label for="t_religion">Religion</label>
        <select id="t_religion" name="religion" style="width:100%">
          <option value="">Select</option>
          <option value="Islam" @selected($val('religion') === 'Islam')>Islam</option>
          <option value="Hindu" @selected($val('religion') === 'Hindu')>Hindu</option>
        </select>
      </div>
      <div>
        <label for="t_blood">Blood Group</label>
        <select id="t_blood" name="blood_group" style="width:100%">
          <option value="">Select</option>
          @foreach (\App\Models\Student::BLOOD_GROUPS as $bg)
            <option value="{{ $bg }}" @selected($val('blood_group') === $bg)>{{ $bg }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label for="t_marital">Marital Status</label>
        <select id="t_marital" name="marital_status" style="width:100%">
          <option value="">Select</option>
          <option value="single" @selected($val('marital_status') === 'single')>Single</option>
          <option value="married" @selected($val('marital_status') === 'married')>Married</option>
          <option value="divorced" @selected($val('marital_status') === 'divorced')>Divorced</option>
          <option value="widowed" @selected($val('marital_status') === 'widowed')>Widowed</option>
        </select>
      </div>
      <div>
        <label for="t_qual">Highest Qualification</label>
        <input id="t_qual" name="qualification" value="{{ $val('qualification') }}" placeholder="e.g. M.Sc., B.Ed." style="width:100%">
      </div>
    </div>

    <div class="row" style="margin-top:.5rem">
      <div>
        <label for="t_father">Father's Name</label>
        <input id="t_father" name="father_name" value="{{ $val('father_name') }}" style="width:100%">
      </div>
      <div>
        <label for="t_mother">Mother's Name</label>
        <input id="t_mother" name="mother_name" value="{{ $val('mother_name') }}" style="width:100%">
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Address</span>
        <h2>Present &amp; Permanent Address</h2>
      </div>
    </div>

    <div class="inset-panel" style="margin-bottom:1rem">
      <h3 style="margin-bottom:.65rem">Present Address</h3>
      <div class="row">
        <div><label>Division</label><input name="present_address[division]" value="{{ $presAddr['division'] ?? '' }}" data-taddr-present="division" style="width:100%"></div>
        <div><label>District</label><input name="present_address[district]" value="{{ $presAddr['district'] ?? '' }}" data-taddr-present="district" style="width:100%"></div>
        <div><label>Upazila / Thana</label><input name="present_address[upazila]" value="{{ $presAddr['upazila'] ?? '' }}" data-taddr-present="upazila" style="width:100%"></div>
      </div>
      <div class="row">
        <div><label>Post Office</label><input name="present_address[post_office]" value="{{ $presAddr['post_office'] ?? '' }}" data-taddr-present="post_office" style="width:100%"></div>
        <div><label>Village / Area</label><input name="present_address[village]" value="{{ $presAddr['village'] ?? '' }}" data-taddr-present="village" style="width:100%"></div>
        <div><label>Postal Code</label><input name="present_address[postal_code]" value="{{ $presAddr['postal_code'] ?? '' }}" data-taddr-present="postal_code" style="width:100%"></div>
      </div>
      <div class="row">
        <div><label>Full Present Address</label><input name="present_address[full_address]" value="{{ $presAddr['full_address'] ?? '' }}" data-taddr-present="full_address" style="width:100%"></div>
      </div>
    </div>

    <div class="inset-panel">
      <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.65rem;margin-bottom:.65rem">
        <h3 style="margin:0">Permanent Address</h3>
        <label class="check-label">
          <input type="checkbox" id="tSameAddressCheck" name="permanent_same_as_present" value="1" @checked($sameAddr)>
          <span><strong>Permanent Address Same as Present Address</strong></span>
        </label>
      </div>
      <div id="tPermanentAddressFields">
        <div class="row">
          <div><label>Division</label><input name="permanent_address[division]" value="{{ $permAddr['division'] ?? '' }}" data-taddr-perm="division" style="width:100%"></div>
          <div><label>District</label><input name="permanent_address[district]" value="{{ $permAddr['district'] ?? '' }}" data-taddr-perm="district" style="width:100%"></div>
          <div><label>Upazila / Thana</label><input name="permanent_address[upazila]" value="{{ $permAddr['upazila'] ?? '' }}" data-taddr-perm="upazila" style="width:100%"></div>
        </div>
        <div class="row">
          <div><label>Post Office</label><input name="permanent_address[post_office]" value="{{ $permAddr['post_office'] ?? '' }}" data-taddr-perm="post_office" style="width:100%"></div>
          <div><label>Village / Area</label><input name="permanent_address[village]" value="{{ $permAddr['village'] ?? '' }}" data-taddr-perm="village" style="width:100%"></div>
          <div><label>Postal Code</label><input name="permanent_address[postal_code]" value="{{ $permAddr['postal_code'] ?? '' }}" data-taddr-perm="postal_code" style="width:100%"></div>
        </div>
        <div class="row">
          <div><label>Full Permanent Address</label><input name="permanent_address[full_address]" value="{{ $permAddr['full_address'] ?? '' }}" data-taddr-perm="full_address" style="width:100%"></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <span class="eyebrow">Emergency</span>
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
        <span class="eyebrow">Private Documents</span>
        <h2>Photo, NID Card &amp; Certificate Uploads</h2>
        <p class="mute" style="margin-top:.15rem">Stored privately outside public web root. Allowed: JPG, JPEG, PNG (Photo) and JPG, JPEG, PNG, PDF (Documents), max 5 MB each.</p>
      </div>
    </div>

    <div class="grid grid-2">
      @foreach ($docTypes as $docKey => $docMeta)
        @php($existingDoc = $existingDocs->get($docKey))
        <div class="inset-panel">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;margin-bottom:.45rem">
            <label for="tdoc_{{ $docKey }}" style="margin:0;font-weight:600;color:var(--text)">{{ $docMeta['label'] }}</label>
            <span class="mute" style="font-size:.75rem">{{ strtoupper(str_replace(',', ', ', $docMeta['mimes'])) }} · Max {{ \App\Services\Teachers\TeacherDocumentService::MAX_FILE_SIZE_MB }} MB</span>
          </div>

          @if ($existingDoc)
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.45rem .6rem;background:var(--surface);border-radius:8px;margin-bottom:.5rem">
              <a href="{{ route('teachers.documents.show', [$teacher->uid, $existingDoc->id]) }}" target="_blank" style="font-size:.82rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $existingDoc->original_name }}</a>
              <label class="check-label" style="font-size:.78rem;color:var(--danger)">
                <input type="checkbox" name="remove_documents[]" value="{{ $docKey }}">
                <span>Remove</span>
              </label>
            </div>
          @endif

          <div data-upload-wrap>
            <input
              type="file"
              id="tdoc_{{ $docKey }}"
              name="documents[{{ $docKey }}]"
              accept="{{ $docMeta['accept'] }}"
              data-tdoc-input="{{ $docKey }}"
              data-allowed-exts="{{ $docMeta['mimes'] }}"
              data-max-bytes="{{ \App\Services\Teachers\TeacherDocumentService::MAX_FILE_SIZE_BYTES }}"
              style="width:100%"
            >
            <div data-file-error style="color:var(--danger,#c62828);font-size:.78rem;margin-top:.35rem;display:none"></div>
          </div>
          <div data-tdoc-preview="{{ $docKey }}" style="display:none;margin-top:.55rem;align-items:center;justify-content:space-between;gap:.6rem;padding:.45rem .6rem;background:var(--surface);border-radius:8px">
            <div style="display:flex;align-items:center;gap:.55rem;min-width:0">
              <img data-tdoc-img alt="Preview" style="display:none;width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--border)">
              <span data-tdoc-name class="mute" style="font-size:.82rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
            </div>
            <button type="button" class="ghost sm" data-tdoc-clear="{{ $docKey }}">Clear</button>
          </div>
        </div>
      @endforeach
    </div>
  </div>

  <div class="card" style="display:flex;justify-content:flex-end;gap:.55rem">
    <a class="btn sec" href="{{ $isEdit ? route('teachers.show', $teacher->uid) : route('teachers.index') }}">Cancel</a>
    <button type="submit">{{ $isEdit ? 'Save Staff Changes' : 'Save Staff' }}</button>
  </div>
</form>

<script>
(function () {
  const roleSelect = document.getElementById('t_role');
  const teachWrap = document.getElementById('teachingSpecialistWrap');
  roleSelect?.addEventListener('change', () => {
    if (teachWrap) {
      teachWrap.style.display = (roleSelect.value === 'teacher' || roleSelect.value === 'head_teacher') ? '' : 'none';
    }
  });
  const sameCheck = document.getElementById('tSameAddressCheck');
  const permWrap = document.getElementById('tPermanentAddressFields');
  function syncSame() {
    if (!sameCheck || !permWrap) return;
    if (sameCheck.checked) {
      document.querySelectorAll('[data-taddr-present]').forEach((src) => {
        const dst = document.querySelector('[data-taddr-perm="' + src.dataset.taddrPresent + '"]');
        if (dst) { dst.value = src.value; dst.readOnly = true; }
      });
      permWrap.style.opacity = '0.68';
    } else {
      document.querySelectorAll('[data-taddr-perm]').forEach((dst) => { dst.readOnly = false; });
      permWrap.style.opacity = '1';
    }
  }
  sameCheck?.addEventListener('change', syncSame);
  document.querySelectorAll('[data-taddr-present]').forEach((src) => {
    src.addEventListener('input', () => { if (sameCheck?.checked) syncSame(); });
  });
  syncSame();

  document.querySelectorAll('[data-tdoc-input]').forEach((input) => {
    const key = input.dataset.tdocInput;
    const box = document.querySelector('[data-tdoc-preview="' + key + '"]');
    const img = box?.querySelector('[data-tdoc-img]');
    const nameEl = box?.querySelector('[data-tdoc-name]');
    const clearBtn = box?.querySelector('[data-tdoc-clear]');
    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (!file || !box) { if (box) box.style.display = 'none'; return; }
      box.style.display = 'flex';
      if (nameEl) nameEl.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
      if (img) {
        if (file.type.startsWith('image/')) {
          img.src = URL.createObjectURL(file);
          img.style.display = 'block';
        } else { img.style.display = 'none'; }
      }
    });
    clearBtn?.addEventListener('click', () => { input.value = ''; if (box) box.style.display = 'none'; });
  });
})();
</script>
