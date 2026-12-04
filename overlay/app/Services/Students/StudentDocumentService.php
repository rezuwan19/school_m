<?php

namespace App\Services\Students;

use App\Models\AuditLog;
use App\Models\PersonEvent;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentVerification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StudentDocumentService
{
    /**
     * Supported document slots for student registration and verification.
     *
     * @var array<string, array{label: string, mimes: string, accept: string, sensitive: bool, only_others?: bool}>
     */
    public const DOC_TYPES = [
        'student_photo' => [
            'label' => 'Student Passport-Size Photograph',
            'mimes' => 'jpg,jpeg,png',
            'accept' => '.jpg,.jpeg,.png',
            'sensitive' => false,
        ],
        'birth_certificate' => [
            'label' => 'Student Birth Certificate Scan',
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'father_nid_front' => [
            'label' => "Father's NID (Front Side)",
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'father_nid_back' => [
            'label' => "Father's NID (Back Side)",
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'mother_nid_front' => [
            'label' => "Mother's NID (Front Side)",
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'mother_nid_back' => [
            'label' => "Mother's NID (Back Side)",
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'guardian_nid_front' => [
            'label' => "Other Guardian's NID (Front Side)",
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
            'only_others' => true,
        ],
        'guardian_nid_back' => [
            'label' => "Other Guardian's NID (Back Side)",
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
            'only_others' => true,
        ],
        'blood_group_report' => [
            'label' => 'Student Blood Group Test Report',
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
    ];

    public const DOC_STATUSES = [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'correction_required' => 'Correction Required',
    ];

    public function canViewSensitive(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
    }

    public function canVerify(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
    }

    /**
     * Store or replace a student document privately on the non-public local disk.
     */
    public function storeUpload(Student $student, string $docType, UploadedFile $file, ?int $userId = null): StudentDocument
    {
        return DB::transaction(function () use ($student, $docType, $file, $userId) {
            $disk = 'local';
            $existing = StudentDocument::query()
                ->where('student_id', $student->id)
                ->where('doc_type', $docType)
                ->first();

            if ($existing && $existing->file_path && Storage::disk($existing->disk)->exists($existing->file_path)) {
                Storage::disk($existing->disk)->delete($existing->file_path);
            }

            $storedPath = $file->store("private/student-docs/{$student->uid}", $disk);

            $doc = StudentDocument::updateOrCreate(
                ['student_id' => $student->id, 'doc_type' => $docType],
                [
                    'disk' => $disk,
                    'file_path' => $storedPath,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                    'mime_type' => $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream',
                    'file_size' => (int) $file->getSize(),
                    'verification_status' => 'pending',
                    'remarks' => null,
                    'uploaded_by' => $userId,
                    'verified_by' => null,
                    'verified_at' => null,
                ]
            );

            if ($docType === 'student_photo') {
                $student->update(['photo_path' => $storedPath]);
            }

            AuditLog::record(
                $existing ? 'student_document.replaced' : 'student_document.uploaded',
                $doc,
                $existing ? ['doc_type' => $docType, 'original_name' => $existing->original_name] : null,
                ['student_uid' => $student->uid, 'doc_type' => $docType, 'original_name' => $doc->original_name],
                $userId
            );

            return $doc;
        });
    }

    public function removeDocument(StudentDocument $doc, ?int $userId = null): void
    {
        DB::transaction(function () use ($doc, $userId) {
            $student = $doc->student;
            if ($doc->file_path && Storage::disk($doc->disk)->exists($doc->file_path)) {
                Storage::disk($doc->disk)->delete($doc->file_path);
            }

            if ($doc->doc_type === 'student_photo' && $student) {
                $student->update(['photo_path' => null]);
            }

            AuditLog::record(
                'student_document.deleted',
                $student,
                ['doc_type' => $doc->doc_type, 'original_name' => $doc->original_name],
                null,
                $userId
            );

            $doc->delete();
        });
    }

    public function verifyDocument(StudentDocument $doc, string $status, ?string $remarks, int $userId): void
    {
        DB::transaction(function () use ($doc, $status, $remarks, $userId) {
            $from = $doc->verification_status;

            $doc->update([
                'verification_status' => $status,
                'remarks' => $remarks,
                'verified_by' => $userId,
                'verified_at' => now(),
            ]);

            StudentVerification::create([
                'student_id' => $doc->student_id,
                'student_document_id' => $doc->id,
                'target_type' => 'document',
                'doc_type' => $doc->doc_type,
                'action' => $status,
                'from_status' => $from,
                'to_status' => $status,
                'remarks' => $remarks,
                'acted_by' => $userId,
                'created_at' => now(),
            ]);

            AuditLog::record(
                'student_document.verified',
                $doc,
                ['verification_status' => $from],
                ['verification_status' => $status, 'doc_type' => $doc->doc_type, 'remarks' => $remarks],
                $userId
            );
        });
    }

    public function updateRegistrationStatus(Student $student, string $status, ?string $remarks, ?int $userId = null): void
    {
        DB::transaction(function () use ($student, $status, $remarks, $userId) {
            $from = $student->registration_status;

            $student->update([
                'registration_status' => $status,
                'verification_remarks' => $remarks,
            ]);

            StudentVerification::create([
                'student_id' => $student->id,
                'student_document_id' => null,
                'target_type' => 'registration',
                'doc_type' => null,
                'action' => $status,
                'from_status' => $from,
                'to_status' => $status,
                'remarks' => $remarks,
                'acted_by' => $userId,
                'created_at' => now(),
            ]);

            PersonEvent::record('student', $student->id, 'registration_' . $status, today()->toDateString(), [
                'from' => $from,
                'to' => $status,
                'remarks' => $remarks,
            ], $userId);

            AuditLog::record(
                'student_registration.verified',
                $student,
                ['registration_status' => $from],
                ['registration_status' => $status, 'remarks' => $remarks],
                $userId
            );
        });
    }
}
