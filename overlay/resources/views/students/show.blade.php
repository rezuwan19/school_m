@extends('layout')
@section('title', $data['identity']['name'] ?? 'Student')
@section('content')
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;margin-bottom:.65rem">
  <a class="back-link" href="{{ route('students.index') }}" style="margin-bottom:0">&larr; Students</a>
  <div style="display:flex;flex-wrap:wrap;gap:.45rem">
    @if ($canManage)
      <a class="btn sec sm" href="{{ route('students.edit', $student->uid) }}">
        {{ $student->registration_status === 'draft' ? 'Continue & Submit Draft' : 'Edit Registration / Info' }}
      </a>
    @endif
    <a class="btn sec sm" href="{{ route('students.idcard', $student->uid) }}" target="_blank">ID card (with barcode)</a>
    <a class="btn sec sm" href="{{ route('admit_cards.index') }}">Admit Cards</a>
    @can('scan.use')
      <a class="btn sec sm" href="{{ route('scan.show', $student->uid) }}">Scan view</a>
    @endcan
  </div>
</div>

@if ($student->isOldStudent())
<div class="inset-panel" style="margin-bottom:.85rem;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem">
  <div>
    <span class="tag ok">Old Student</span>
    <span class="mute" style="margin-left:.4rem">
      Session Fee: {{ \App\Models\Student::SESSION_FEE_STATUSES[$student->session_fee_status ?? 'paid_before_live'] ?? 'Already Paid (Pre-launch)' }}
    </span>
  </div>
  @if ($student->openingDueRequests()->exists())
    @php($latestDueReq = $student->openingDueRequests()->first())
    <span class="tag {{ $latestDueReq->status === 'approved' ? 'ok' : ($latestDueReq->status === 'changes_requested' ? 'bad' : 'warn') }}">
      Opening Due: {{ \App\Models\OpeningDueRequest::STATUSES[$latestDueReq->status] ?? $latestDueReq->status }}
      (৳{{ number_format((float) ($latestDueReq->accountant_verified_amount ?? $latestDueReq->estimated_amount), 2) }})
    </span>
  @endif
</div>
@endif

@if (in_array($student->registration_status, ['draft', 'correction_required', 'rejected'], true))
<div class="inset-panel" style="margin-bottom:1rem;border:1px solid var(--border)">
  <strong>Registration Status: {{ $student->registrationStatusLabel() }}</strong>
  @if ($student->verification_remarks)
    <div class="mute" style="margin-top:.2rem">Admin Remarks: {{ $student->verification_remarks }}</div>
  @endif
  @if ($canManage)
    <div style="margin-top:.5rem">
      <a class="btn sm" href="{{ route('students.edit', $student->uid) }}">Open Registration Editor &rarr;</a>
    </div>
  @endif
</div>
@endif

@include('partials.profile')

{{-- MODULE 5 & 11: PRIVATE DOCUMENTS & ADMIN VERIFICATION --}}
@if ($canSensitive || $canManage)
<div class="card">
  <div class="card-header">
    <div>
      <span class="eyebrow">Verification &amp; Private Attachments</span>
      <h2>Student Documents &amp; Verification Workflow</h2>
    </div>
    <span class="tag {{ ($student->registration_status ?? 'approved') === 'approved' ? 'ok' : (in_array($student->registration_status, ['rejected', 'correction_required'], true) ? 'bad' : 'warn') }}">
      Registration: {{ $student->registrationStatusLabel() }}
    </span>
  </div>

  @if ($canVerify)
  <form method="post" action="{{ route('students.verify_registration', $student->uid) }}" class="inset-panel row" style="margin-bottom:1rem;align-items:flex-end">
    @csrf
    <div>
      <label for="reg-verify-status">Overall Registration Verification Status</label>
      <select id="reg-verify-status" name="registration_status" style="width:100%">
        @foreach (\App\Models\Student::REGISTRATION_STATUSES as $rsKey => $rsLabel)
          <option value="{{ $rsKey }}" @selected(($student->registration_status ?? 'approved') === $rsKey)>{{ $rsLabel }}</option>
        @endforeach
      </select>
    </div>
    <div style="flex:2.5">
      <label for="reg-verify-remarks">Internal / Correction Remarks</label>
      <input id="reg-verify-remarks" name="remarks" value="{{ $student->verification_remarks }}" placeholder="Optional verification note or correction instructions" style="width:100%">
    </div>
    <div class="fit">
      <button type="submit">Update Registration Status</button>
    </div>
  </form>
  @endif

  @if ($canSensitive)
  <div class="grid grid-2" style="margin-bottom:1rem">
    @foreach ($docTypes as $docKey => $docMeta)
      @php($doc = $documentsByType->get($docKey))
      @if (! empty($docMeta['only_others']) && $student->guardian_type !== 'others' && ! $doc)
        @continue
      @endif
      <div class="inset-panel" style="display:flex;flex-direction:column;justify-content:space-between;gap:.65rem">
        <div>
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem">
            <strong>{{ $docMeta['label'] }}</strong>
            @if ($doc)
              <span class="tag {{ $doc->verification_status === 'approved' ? 'ok' : ($doc->verification_status === 'rejected' ? 'bad' : 'warn') }}">
                {{ $docStatuses[$doc->verification_status] ?? $doc->verification_status }}
              </span>
            @else
              <span class="tag">Not uploaded</span>
            @endif
          </div>

          @if ($doc)
            <div style="display:flex;align-items:center;gap:.75rem;margin-top:.55rem">
              @if ($doc->isImage())
                <a href="{{ route('students.documents.show', [$student->uid, $doc->id]) }}" target="_blank">
                  <img src="{{ route('students.documents.show', [$student->uid, $doc->id]) }}" alt="{{ $docMeta['label'] }}" style="width:56px;height:56px;object-fit:cover;border-radius:8px;border:1px solid var(--border)">
                </a>
              @endif
              <div style="font-size:.82rem;min-width:0">
                <div style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $doc->original_name }}</div>
                <div class="mute num">{{ number_format($doc->file_size / 1024, 1) }} KB</div>
                <div style="display:flex;gap:.5rem;margin-top:.25rem">
                  <a href="{{ route('students.documents.show', [$student->uid, $doc->id]) }}" target="_blank">Preview</a>
                  <a href="{{ route('students.documents.show', [$student->uid, $doc->id, 'download' => 1]) }}">Download</a>
                </div>
              </div>
            </div>
            @if ($doc->remarks)
              <div class="mute" style="font-size:.8rem;margin-top:.4rem">Remarks: {{ $doc->remarks }}</div>
            @endif
          @endif
        </div>

        <div style="border-top:1px solid var(--border);padding-top:.55rem">
          @if ($doc && $canVerify)
            <form method="post" action="{{ route('students.documents.verify', [$student->uid, $doc->id]) }}" class="row" style="margin-bottom:.45rem;align-items:flex-end">
              @csrf
              <div>
                <select name="verification_status" style="width:100%;font-size:.82rem;padding:.35rem .5rem">
                  @foreach ($docStatuses as $dsKey => $dsLabel)
                    <option value="{{ $dsKey }}" @selected($doc->verification_status === $dsKey)>{{ $dsLabel }}</option>
                  @endforeach
                </select>
              </div>
              <div style="flex:1.6">
                <input name="remarks" value="{{ $doc->remarks }}" placeholder="Remarks" style="width:100%;font-size:.82rem;padding:.35rem .5rem">
              </div>
              <div class="fit">
                <button type="submit" class="sec sm">Verify</button>
              </div>
            </form>
          @endif

          @if ($canManage)
            <div data-upload-wrap>
              <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem">
                <form method="post" action="{{ route('students.documents.store', $student->uid) }}" enctype="multipart/form-data" style="display:flex;align-items:center;gap:.4rem;flex:1">
                  @csrf
                  <input type="hidden" name="doc_type" value="{{ $docKey }}">
                  <input
                    type="file"
                    name="file"
                    accept="{{ $docMeta['accept'] }}"
                    data-allowed-exts="{{ $docMeta['mimes'] }}"
                    data-max-bytes="{{ \App\Services\Students\StudentDocumentService::MAX_FILE_SIZE_BYTES }}"
                    required
                    style="font-size:.78rem;width:100%"
                  >
                  <button type="submit" class="sec sm">{{ $doc ? 'Replace' : 'Upload' }}</button>
                </form>
                @if ($doc)
                  <form method="post" action="{{ route('students.documents.destroy', [$student->uid, $doc->id]) }}" data-confirm="Remove {{ $docMeta['label'] }}?">
                    @csrf @method('DELETE')
                    <button type="submit" class="bad sm">Remove</button>
                  </form>
                @endif
              </div>
              <div class="mute" style="font-size:.73rem;margin-top:.25rem">Allowed: {{ strtoupper(str_replace(',', ', ', $docMeta['mimes'])) }} · Max {{ \App\Services\Students\StudentDocumentService::MAX_FILE_SIZE_MB }} MB</div>
              <div data-file-error style="color:var(--danger,#c62828);font-size:.78rem;margin-top:.25rem;display:none"></div>
            </div>
          @endif
        </div>
      </div>
    @endforeach
  </div>

  @if ($verifications->isNotEmpty())
  <details class="apple-disclosure">
    <summary>Verification History ({{ $verifications->count() }})</summary>
    <div class="table-wrap" style="margin-top:.6rem">
      <table>
        <thead>
          <tr><th>Date</th><th>Scope</th><th>Status Transition</th><th>Remarks</th><th>Verified By</th></tr>
        </thead>
        <tbody>
        @foreach ($verifications as $vf)
          <tr>
            <td class="num">{{ $vf->created_at?->format('Y-m-d H:i') }}</td>
            <td>{{ $vf->target_type === 'document' ? ($docTypes[$vf->doc_type]['label'] ?? $vf->doc_type) : 'Overall Registration' }}</td>
            <td><span class="tag">{{ $vf->from_status ?? 'none' }} &rarr; {{ $vf->to_status }}</span></td>
            <td>{{ $vf->remarks ?? '-' }}</td>
            <td>{{ $vf->actor?->name ?? 'System' }}</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </details>
  @endif
  @else
    <p class="mute" style="margin:0">Private identity documents (Birth Certificate, Parent/Guardian NIDs, and Medical Reports) are restricted to authorized school administration.</p>
  @endif
</div>
@endif

@if ($canManage)
<div class="card">
  <div class="card-header">
    <h2>Manage</h2>
    <div class="page-actions">
      <a class="btn sec sm" href="{{ route('students.edit', $student->uid) }}">Edit student details</a>
      <a class="btn sec sm" href="{{ route('students.idcard', $student->uid) }}" target="_blank">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
        ID card (with barcode)
      </a>
      @can('scan.use')
        <a class="btn sec sm" href="{{ route('scan.show', $student->uid) }}">Scan view</a>
      @endcan
    </div>
  </div>

  <div class="inset-panel" style="margin-bottom:1rem">
    <h3>Enrol in a new academic year / promote</h3>
    <p class="mute" style="margin-bottom:.7rem">The ID stays the same; the previous class and roll stay in the history.</p>
    <form method="post" action="{{ route('students.enroll', $student->uid) }}" class="row">@csrf
      <div><label>Academic year</label><select name="academic_year_id" style="width:100%">@foreach ($years as $y)<option value="{{ $y->id }}">{{ $y->name }}</option>@endforeach</select></div>
      <div><label>Class / section</label><select name="section_id" style="width:100%">@foreach ($allSections as $s)<option value="{{ $s->id }}">{{ $s->label() }}</option>@endforeach</select></div>
      <div><label>Roll</label><input type="number" min="1" name="roll_no" required style="width:100%"></div>
      <div><label>Group</label><select name="study_group_id" style="width:100%"><option value="">-</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select></div>
      <div><label>Shift</label><select name="shift" style="width:100%"><option value="">-</option><option value="Morning">Morning</option><option value="Day">Day</option></select></div>
      <div class="fit"><button>Enrol</button></div>
    </form>
  </div>

  <h3>Status</h3>
  @if ($student->status === 'active')
    <form method="post" action="{{ route('students.left', $student->uid) }}" class="row">@csrf
      <div>
        <label>Change status to</label>
        <select name="new_status" style="width:100%">
          <option value="left">Left</option>
          <option value="transferred">Transferred</option>
          <option value="graduated">Graduated</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
      <div><label>Effective date</label><input type="date" name="left_on" value="{{ today()->toDateString() }}" style="width:100%"></div>
      <div style="flex:2.5"><label>Reason</label><input name="reason" style="width:100%"></div>
      <div class="fit"><button class="bad">Update status</button></div>
    </form>
  @else
    <form method="post" action="{{ route('students.readmit', $student->uid) }}">@csrf<button class="sec">Re-activate</button></form>
  @endif
</div>
@endif
@endsection
