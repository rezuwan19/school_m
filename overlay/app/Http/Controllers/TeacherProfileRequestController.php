<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherDocument;
use App\Models\TeacherProfileUpdateRequest;
use App\Models\User;
use App\Services\Teachers\TeacherDocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeacherProfileRequestController extends Controller
{
    public static function buildSnapshot(Teacher $teacher): array
    {
        $teacher->loadMissing('user');

        return [
            'name' => $teacher->user?->name,
            'name_bn' => $teacher->name_bn,
            'email' => $teacher->user?->email,
            'phone' => $teacher->phone ?: $teacher->user?->phone,
            'designation' => $teacher->designation,
            'joined_on' => $teacher->joined_on?->toDateString(),
            'primary_subject_id' => $teacher->primary_subject_id,
            'specialist_note' => $teacher->specialist_note,
            'nid_no' => $teacher->nid_no,
            'birth_certificate_no' => $teacher->birth_certificate_no,
            'date_of_birth' => $teacher->date_of_birth?->toDateString(),
            'gender' => $teacher->gender,
            'religion' => $teacher->religion,
            'blood_group' => $teacher->blood_group,
            'marital_status' => $teacher->marital_status,
            'qualification' => $teacher->qualification,
            'father_name' => $teacher->father_name,
            'mother_name' => $teacher->mother_name,
            'present_address' => $teacher->present_address,
            'permanent_same_as_present' => (bool) $teacher->permanent_same_as_present,
            'permanent_address' => $teacher->permanent_address,
            'emergency_contact_name' => $teacher->emergency_contact_name,
            'emergency_contact_relation' => $teacher->emergency_contact_relation,
            'emergency_contact_mobile' => $teacher->emergency_contact_mobile,
            'emergency_contact_alt_mobile' => $teacher->emergency_contact_alt_mobile,
        ];
    }

    public function editOwn(Request $r)
    {
        $user = $r->user();
        $teacher = $user?->teacher;
        if (! $teacher) {
            return redirect()->route('account.edit');
        }

        $teacher->load(['user.roles', 'documents', 'primarySubject']);

        $pendingRequest = TeacherProfileUpdateRequest::query()
            ->where('teacher_id', $teacher->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $history = TeacherProfileUpdateRequest::with('reviewer')
            ->where('teacher_id', $teacher->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('my_profile.edit', [
            'teacher' => $teacher,
            'pendingRequest' => $pendingRequest,
            'history' => $history,
            'subjects' => Subject::orderBy('name')->get(),
            'docTypes' => TeacherDocumentService::DOC_TYPES,
            'existingDocs' => $teacher->documents->keyBy('doc_type'),
        ]);
    }

    public function submitOwn(Request $r)
    {
        $user = $r->user();
        $teacher = $user?->teacher;
        abort_unless($teacher !== null, 403, 'Only staff accounts with a profile can submit profile updates.');

        $v = $r->validate([
            'name' => ['required', 'string', 'max:150'],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'designation' => ['nullable', 'string', 'max:100'],
            'joined_on' => ['nullable', 'date'],
            'primary_subject_id' => ['nullable', 'exists:subjects,id'],
            'specialist_note' => ['nullable', 'string', 'max:120'],

            'nid_no' => ['nullable', 'string', 'max:40'],
            'birth_certificate_no' => ['nullable', 'string', 'max:60'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'religion' => ['nullable', Rule::in(Student::RELIGIONS)],
            'blood_group' => ['nullable', Rule::in(Student::BLOOD_GROUPS)],
            'marital_status' => ['nullable', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'qualification' => ['nullable', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mother_name' => ['nullable', 'string', 'max:150'],

            'present_address' => ['nullable', 'array'],
            'present_address.division' => ['nullable', 'string', 'max:80'],
            'present_address.district' => ['nullable', 'string', 'max:80'],
            'present_address.upazila' => ['nullable', 'string', 'max:80'],
            'present_address.post_office' => ['nullable', 'string', 'max:80'],
            'present_address.village' => ['nullable', 'string', 'max:120'],
            'present_address.postal_code' => ['nullable', 'string', 'max:20'],
            'present_address.full_address' => ['nullable', 'string', 'max:255'],
            'permanent_same_as_present' => ['nullable', 'boolean'],
            'permanent_address' => ['nullable', 'array'],
            'permanent_address.division' => ['nullable', 'string', 'max:80'],
            'permanent_address.district' => ['nullable', 'string', 'max:80'],
            'permanent_address.upazila' => ['nullable', 'string', 'max:80'],
            'permanent_address.post_office' => ['nullable', 'string', 'max:80'],
            'permanent_address.village' => ['nullable', 'string', 'max:120'],
            'permanent_address.postal_code' => ['nullable', 'string', 'max:20'],
            'permanent_address.full_address' => ['nullable', 'string', 'max:255'],

            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:60'],
            'emergency_contact_mobile' => ['nullable', 'string', 'max:25'],
            'emergency_contact_alt_mobile' => ['nullable', 'string', 'max:25'],

            'teacher_note' => ['nullable', 'string', 'max:500'],

            'documents' => ['nullable', 'array'],
            'documents.teacher_photo' => TeacherDocumentService::validationRulesFor('teacher_photo'),
            'documents.nid' => TeacherDocumentService::validationRulesFor('nid'),
            'documents.birth_certificate' => TeacherDocumentService::validationRulesFor('birth_certificate'),
            'documents.academic_certificate' => TeacherDocumentService::validationRulesFor('academic_certificate'),
            'remove_documents' => ['nullable', 'array'],
            'remove_documents.*' => ['string', Rule::in(array_keys(TeacherDocumentService::DOC_TYPES))],
        ]);

        $presentAddr = is_array($v['present_address'] ?? null) ? $this->cleanAddress($v['present_address']) : null;
        $sameAsPresent = $r->boolean('permanent_same_as_present');
        $permAddr = $sameAsPresent
            ? $presentAddr
            : (is_array($v['permanent_address'] ?? null) ? $this->cleanAddress($v['permanent_address']) : null);

        $proposedData = [
            'name' => trim((string) $v['name']),
            'name_bn' => $this->nullIfBlank($v['name_bn'] ?? null),
            'email' => trim((string) $v['email']),
            'phone' => $this->nullIfBlank($v['phone'] ?? null),
            'designation' => $this->nullIfBlank($v['designation'] ?? null) ?? $teacher->designation,
            'joined_on' => $this->nullIfBlank($v['joined_on'] ?? null),
            'primary_subject_id' => ! empty($v['primary_subject_id']) ? (int) $v['primary_subject_id'] : null,
            'specialist_note' => $this->nullIfBlank($v['specialist_note'] ?? null),
            'nid_no' => $this->nullIfBlank($v['nid_no'] ?? null),
            'birth_certificate_no' => $this->nullIfBlank($v['birth_certificate_no'] ?? null),
            'date_of_birth' => $this->nullIfBlank($v['date_of_birth'] ?? null),
            'gender' => $this->nullIfBlank($v['gender'] ?? null),
            'religion' => $this->nullIfBlank($v['religion'] ?? null),
            'blood_group' => $this->nullIfBlank($v['blood_group'] ?? null),
            'marital_status' => $this->nullIfBlank($v['marital_status'] ?? null),
            'qualification' => $this->nullIfBlank($v['qualification'] ?? null),
            'father_name' => $this->nullIfBlank($v['father_name'] ?? null),
            'mother_name' => $this->nullIfBlank($v['mother_name'] ?? null),
            'present_address' => $presentAddr,
            'permanent_same_as_present' => $sameAsPresent,
            'permanent_address' => $permAddr,
            'emergency_contact_name' => $this->nullIfBlank($v['emergency_contact_name'] ?? null),
            'emergency_contact_relation' => $this->nullIfBlank($v['emergency_contact_relation'] ?? null),
            'emergency_contact_mobile' => $this->nullIfBlank($v['emergency_contact_mobile'] ?? null),
            'emergency_contact_alt_mobile' => $this->nullIfBlank($v['emergency_contact_alt_mobile'] ?? null),
            'remove_documents' => array_values(array_unique($v['remove_documents'] ?? [])),
        ];

        $existingPending = TeacherProfileUpdateRequest::query()
            ->where('teacher_id', $teacher->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $stagedDocs = $existingPending?->proposed_documents ?? [];
        $files = $r->file('documents', []);

        if (is_array($files)) {
            foreach (TeacherDocumentService::DOC_TYPES as $docType => $meta) {
                if (! empty($files[$docType])) {
                    $file = $files[$docType];
                    // Delete previous staged file for this docType if revising a pending request
                    if (! empty($stagedDocs[$docType]['file_path'])) {
                        $prevDisk = $stagedDocs[$docType]['disk'] ?? 'local';
                        if (Storage::disk($prevDisk)->exists($stagedDocs[$docType]['file_path'])) {
                            Storage::disk($prevDisk)->delete($stagedDocs[$docType]['file_path']);
                        }
                    }

                    $storedPath = $file->store("private/teacher-doc-requests/{$teacher->uid}", 'local');
                    $stagedDocs[$docType] = [
                        'disk' => 'local',
                        'file_path' => $storedPath,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                        'mime_type' => $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream',
                        'file_size' => (int) $file->getSize(),
                    ];

                    // If uploading a new file for this slot, don't also mark it for removal
                    $proposedData['remove_documents'] = array_values(array_diff($proposedData['remove_documents'], [$docType]));
                }
            }
        }

        $snapshot = self::buildSnapshot($teacher);

        if ($existingPending) {
            $existingPending->update([
                'submitted_by' => $user->id,
                'current_snapshot' => $snapshot,
                'proposed_data' => $proposedData,
                'proposed_documents' => $stagedDocs !== [] ? $stagedDocs : null,
                'teacher_note' => $this->nullIfBlank($v['teacher_note'] ?? null),
            ]);
            $reqModel = $existingPending;
        } else {
            $reqModel = TeacherProfileUpdateRequest::create([
                'teacher_id' => $teacher->id,
                'submitted_by' => $user->id,
                'status' => 'pending',
                'current_snapshot' => $snapshot,
                'proposed_data' => $proposedData,
                'proposed_documents' => $stagedDocs !== [] ? $stagedDocs : null,
                'teacher_note' => $this->nullIfBlank($v['teacher_note'] ?? null),
            ]);
        }

        AuditLog::record(
            'teacher_profile_request.submitted',
            $reqModel,
            null,
            [
                'teacher_uid' => $teacher->uid,
                'changed_fields' => array_keys($reqModel->changedFields()),
                'staged_documents' => array_keys($stagedDocs),
            ],
            $user->id,
            $r->ip(),
            "Submitted profile update request #{$reqModel->id} for {$teacher->uid} ({$user->name})"
        );

        return redirect()->route('my_profile.edit')
            ->with('status', 'Profile update request sent to Headmaster / Principal / Super Admin. Your changes will become visible once approved.');
    }

    public function cancelOwn(Request $r)
    {
        $user = $r->user();
        $teacher = $user?->teacher;
        abort_unless($teacher !== null, 403);

        $pending = TeacherProfileUpdateRequest::query()
            ->where('teacher_id', $teacher->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if ($pending) {
            $this->deleteStagedFiles($pending->proposed_documents ?? []);
            AuditLog::record('teacher_profile_request.cancelled', $pending, null, ['teacher_uid' => $teacher->uid], $user->id, $r->ip(), "Cancelled pending profile update request #{$pending->id}");
            $pending->delete();
        }

        return redirect()->route('my_profile.edit')->with('status', 'Pending profile update request cancelled.');
    }

    public function previewStagedDocument(Request $r, TeacherProfileUpdateRequest $profileRequest, string $docType)
    {
        $user = $r->user();
        $profileRequest->loadMissing('teacher');

        $isOwner = $profileRequest->teacher && (int) $profileRequest->teacher->user_id === (int) $user->id;
        $isApprover = $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
        abort_unless($isOwner || $isApprover, 403);

        $docs = $profileRequest->proposed_documents ?? [];
        abort_unless(! empty($docs[$docType]['file_path']), 404);

        $meta = $docs[$docType];
        $disk = $meta['disk'] ?? 'local';
        abort_unless(Storage::disk($disk)->exists($meta['file_path']), 404);

        return Storage::disk($disk)->response(
            $meta['file_path'],
            $meta['original_name'] ?? basename($meta['file_path']),
            ['Content-Type' => $meta['mime_type'] ?? 'application/octet-stream']
        );
    }

    public function review(Request $r, TeacherProfileUpdateRequest $profileRequest, TeacherDocumentService $docSvc)
    {
        $reviewer = $r->user();
        abort_unless($reviewer && $reviewer->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);
        abort_unless($profileRequest->status === 'pending', 422, 'This request has already been processed.');

        $profileRequest->loadMissing('teacher.user');
        $teacher = $profileRequest->teacher;
        abort_unless($teacher !== null, 404);

        // If Headmaster submitted their own profile change, Principal or Super Admin approves it
        if ((int) $profileRequest->submitted_by === (int) $reviewer->id && ! $reviewer->hasAnyRole(['super_admin', 'principal'])) {
            abort(403, 'Headmaster self-profile requests must be approved by Principal or Super Admin.');
        }

        $v = $r->validate([
            'decision' => ['required', 'in:approve,reject'],
            'review_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        if ($v['decision'] === 'reject') {
            $this->deleteStagedFiles($profileRequest->proposed_documents ?? []);
            $profileRequest->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewer->id,
                'review_remarks' => $this->nullIfBlank($v['review_remarks'] ?? null) ?? 'Rejected by reviewer.',
                'reviewed_at' => now(),
                'proposed_documents' => null,
            ]);

            AuditLog::record(
                'teacher_profile_request.rejected',
                $teacher,
                null,
                ['request_id' => $profileRequest->id, 'remarks' => $profileRequest->review_remarks],
                $reviewer->id,
                $r->ip(),
                "Rejected profile update request #{$profileRequest->id} for {$teacher->uid}"
            );

            return back()->with('status', "Profile update request for {$teacher->user?->name} rejected.");
        }

        $p = $profileRequest->proposed_data ?? [];
        $newEmail = trim((string) ($p['email'] ?? $teacher->user?->email ?? ''));
        if ($newEmail !== '' && User::where('email', $newEmail)->where('id', '!=', $teacher->user_id)->exists()) {
            return back()->withErrors(['email' => "Cannot approve: email '{$newEmail}' is already taken by another user."]);
        }

        DB::transaction(function () use ($reviewer, $r, $profileRequest, $teacher, $p, $newEmail, $v, $docSvc) {
            if ($teacher->user) {
                $teacher->user->update([
                    'name' => $p['name'] ?? $teacher->user->name,
                    'email' => $newEmail !== '' ? $newEmail : $teacher->user->email,
                    'phone' => $p['phone'] ?? null,
                ]);
            }

            $teacherFields = [
                'name_bn', 'designation', 'phone', 'joined_on',
                'primary_subject_id', 'specialist_note',
                'nid_no', 'birth_certificate_no', 'date_of_birth',
                'gender', 'religion', 'blood_group', 'marital_status',
                'qualification', 'father_name', 'mother_name',
                'present_address', 'permanent_same_as_present', 'permanent_address',
                'emergency_contact_name', 'emergency_contact_relation',
                'emergency_contact_mobile', 'emergency_contact_alt_mobile',
            ];

            $updates = [];
            foreach ($teacherFields as $f) {
                if (array_key_exists($f, $p)) {
                    $updates[$f] = $p[$f];
                }
            }
            if (! $teacher->isTeachingStaff()) {
                $updates['primary_subject_id'] = null;
                $updates['specialist_note'] = null;
            }
            $teacher->update($updates);

            // Handle document removals requested by teacher
            foreach (($p['remove_documents'] ?? []) as $remType) {
                $existingDoc = $teacher->documents()->where('doc_type', $remType)->first();
                if ($existingDoc) {
                    $docSvc->removeDocument($existingDoc, $reviewer->id);
                }
            }

            // Promote staged documents into live private/teacher-docs/{uid}
            $stagedDocs = $profileRequest->proposed_documents ?? [];
            foreach ($stagedDocs as $docType => $meta) {
                $disk = $meta['disk'] ?? 'local';
                $stagedPath = $meta['file_path'] ?? '';
                if ($stagedPath === '' || ! Storage::disk($disk)->exists($stagedPath)) {
                    continue;
                }

                $existingDoc = TeacherDocument::query()
                    ->where('teacher_id', $teacher->id)
                    ->where('doc_type', $docType)
                    ->first();

                if ($existingDoc && $existingDoc->file_path && Storage::disk($existingDoc->disk)->exists($existingDoc->file_path)) {
                    Storage::disk($existingDoc->disk)->delete($existingDoc->file_path);
                }

                $ext = pathinfo($stagedPath, PATHINFO_EXTENSION) ?: match (strtolower((string) ($meta['mime_type'] ?? ''))) {
                    'image/jpeg', 'image/jpg' => 'jpg',
                    'image/png' => 'png',
                    'application/pdf' => 'pdf',
                    default => 'bin',
                };
                $finalPath = "private/teacher-docs/{$teacher->uid}/" . Str::random(32) . '.' . $ext;
                $moved = false;
                try {
                    $moved = Storage::disk($disk)->move($stagedPath, $finalPath);
                } catch (\Throwable) {
                    $moved = false;
                }
                if (! $moved || ! Storage::disk($disk)->exists($finalPath)) {
                    $bytes = Storage::disk($disk)->get($stagedPath);
                    Storage::disk($disk)->put($finalPath, $bytes);
                    if (Storage::disk($disk)->exists($finalPath)) {
                        Storage::disk($disk)->delete($stagedPath);
                    }
                }

                TeacherDocument::updateOrCreate(
                    ['teacher_id' => $teacher->id, 'doc_type' => $docType],
                    [
                        'disk' => $disk,
                        'file_path' => $finalPath,
                        'original_name' => $meta['original_name'] ?? basename($finalPath),
                        'mime_type' => $meta['mime_type'] ?? 'application/octet-stream',
                        'file_size' => (int) ($meta['file_size'] ?? 0),
                        'uploaded_by' => $profileRequest->submitted_by ?? $reviewer->id,
                    ]
                );

                if ($docType === 'teacher_photo') {
                    $teacher->update(['photo_path' => $finalPath]);
                }
            }

            $profileRequest->update([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'review_remarks' => $this->nullIfBlank($v['review_remarks'] ?? null),
                'reviewed_at' => now(),
            ]);

            AuditLog::record(
                'teacher_profile_request.approved',
                $teacher,
                $profileRequest->current_snapshot,
                [
                    'request_id' => $profileRequest->id,
                    'changed_fields' => array_keys($profileRequest->changedFields()),
                    'promoted_documents' => array_keys($stagedDocs),
                ],
                $reviewer->id,
                $r->ip(),
                "Approved profile update request #{$profileRequest->id} for {$teacher->uid} ({$teacher->user?->name})"
            );
        });

        return back()->with('status', "Approved & published profile updates for {$teacher->fresh()->user?->name} ({$teacher->uid}).");
    }

    private function nullIfBlank(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s !== '' ? $s : null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return ?array<string, ?string>
     */
    private function cleanAddress(array $raw): ?array
    {
        $keys = ['division', 'district', 'upazila', 'post_office', 'village', 'postal_code', 'full_address'];
        $clean = [];
        $hasAny = false;
        foreach ($keys as $k) {
            $val = isset($raw[$k]) ? trim((string) $raw[$k]) : '';
            $clean[$k] = $val !== '' ? $val : null;
            if ($val !== '') {
                $hasAny = true;
            }
        }

        return $hasAny ? $clean : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $stagedDocs
     */
    private function deleteStagedFiles(array $stagedDocs): void
    {
        foreach ($stagedDocs as $meta) {
            $disk = $meta['disk'] ?? 'local';
            $path = $meta['file_path'] ?? '';
            if ($path !== '' && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }
}
