<?php

namespace App\Services\Teachers;

use App\Models\AuditLog;
use App\Models\Teacher;
use App\Models\TeacherDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TeacherDocumentService
{
    /**
     * @var array<string, array{label: string, mimes: string, accept: string, sensitive: bool}>
     */
    public const DOC_TYPES = [
        'teacher_photo' => [
            'label' => 'Teacher Passport-Size Photograph',
            'mimes' => 'jpg,jpeg,png',
            'accept' => '.jpg,.jpeg,.png',
            'sensitive' => false,
        ],
        'nid' => [
            'label' => 'NID Card',
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'birth_certificate' => [
            'label' => 'Birth Certificate Scan',
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
        'academic_certificate' => [
            'label' => 'Highest Academic / Training Certificate',
            'mimes' => 'jpg,jpeg,png,pdf',
            'accept' => '.jpg,.jpeg,.png,.pdf',
            'sensitive' => true,
        ],
    ];

    public const MAX_FILE_SIZE_MB = 5;

    public const MAX_FILE_SIZE_KB = self::MAX_FILE_SIZE_MB * 1024;

    public const MAX_FILE_SIZE_BYTES = self::MAX_FILE_SIZE_KB * 1024;

    /**
     * Build Laravel validation rules for a given teacher document slot.
     *
     * @return array<int, string>
     */
    public static function validationRulesFor(string $docType, string $presenceRule = 'nullable'): array
    {
        $mimes = self::DOC_TYPES[$docType]['mimes'] ?? 'jpg,jpeg,png';

        return [$presenceRule, 'file', "mimes:{$mimes}", 'max:' . self::MAX_FILE_SIZE_KB];
    }

    public function canViewSensitive(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
    }

    public function storeUpload(Teacher $teacher, string $docType, UploadedFile $file, ?int $userId = null): TeacherDocument
    {
        return DB::transaction(function () use ($teacher, $docType, $file, $userId) {
            $disk = 'local';
            $existing = TeacherDocument::query()
                ->where('teacher_id', $teacher->id)
                ->where('doc_type', $docType)
                ->first();

            if ($existing && $existing->file_path && Storage::disk($existing->disk)->exists($existing->file_path)) {
                Storage::disk($existing->disk)->delete($existing->file_path);
            }

            $storedPath = $file->store("private/teacher-docs/{$teacher->uid}", $disk);

            $doc = TeacherDocument::updateOrCreate(
                ['teacher_id' => $teacher->id, 'doc_type' => $docType],
                [
                    'disk' => $disk,
                    'file_path' => $storedPath,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                    'mime_type' => $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream',
                    'file_size' => (int) $file->getSize(),
                    'uploaded_by' => $userId,
                ]
            );

            if ($docType === 'teacher_photo') {
                $teacher->update(['photo_path' => $storedPath]);
            }

            AuditLog::record(
                $existing ? 'teacher_document.replaced' : 'teacher_document.uploaded',
                $doc,
                null,
                ['teacher_uid' => $teacher->uid, 'doc_type' => $docType, 'original_name' => $doc->original_name],
                $userId
            );

            return $doc;
        });
    }

    public function removeDocument(TeacherDocument $doc, ?int $userId = null): void
    {
        DB::transaction(function () use ($doc, $userId) {
            $teacher = $doc->teacher;
            if ($doc->file_path && Storage::disk($doc->disk)->exists($doc->file_path)) {
                Storage::disk($doc->disk)->delete($doc->file_path);
            }

            if ($doc->doc_type === 'teacher_photo' && $teacher) {
                $teacher->update(['photo_path' => null]);
            }

            AuditLog::record(
                'teacher_document.deleted',
                $teacher,
                ['doc_type' => $doc->doc_type, 'original_name' => $doc->original_name],
                null,
                $userId
            );

            $doc->delete();
        });
    }
}
