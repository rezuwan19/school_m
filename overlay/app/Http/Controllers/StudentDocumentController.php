<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Services\Students\StudentDocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StudentDocumentController extends Controller
{
    public function show(Request $r, Student $student, StudentDocument $document, StudentDocumentService $svc)
    {
        abort_unless($document->student_id === $student->id, 404);
        $u = $r->user();
        abort_unless($u !== null, 403);

        $meta = StudentDocumentService::DOC_TYPES[$document->doc_type] ?? ['sensitive' => true];
        if (! empty($meta['sensitive'])) {
            abort_unless($svc->canViewSensitive($u), 403, 'You are not authorized to access private identity or medical documents.');
            AuditLog::record('student_document.viewed', $document, null, [
                'student_uid' => $student->uid,
                'doc_type' => $document->doc_type,
            ], $u->id);
        } else {
            abort_unless($u->can('students.view') || $u->can('scan.use') || $u->can('attendance.scan'), 403);
        }

        abort_unless(Storage::disk($document->disk)->exists($document->file_path), 404);

        $fullPath = Storage::disk($document->disk)->path($document->file_path);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $document->original_name ?: ($document->doc_type . '.bin'));

        if ($r->boolean('download')) {
            return response()->download($fullPath, $safeName, [
                'Content-Type' => $document->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->file($fullPath, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $r, Student $student, StudentDocumentService $svc)
    {
        abort_unless($r->user()?->can('students.update'), 403);

        $docTypes = array_keys(StudentDocumentService::DOC_TYPES);
        $r->validate([
            'doc_type' => ['required', Rule::in($docTypes)],
        ]);

        $docType = (string) $r->input('doc_type');
        $mimes = StudentDocumentService::DOC_TYPES[$docType]['mimes'];
        $r->validate([
            'file' => ['required', 'file', "mimes:{$mimes}", 'max:5120'],
        ]);

        $svc->storeUpload($student, $docType, $r->file('file'), $r->user()->id);

        return back()->with('status', StudentDocumentService::DOC_TYPES[$docType]['label'] . ' uploaded.');
    }

    public function destroy(Request $r, Student $student, StudentDocument $document, StudentDocumentService $svc)
    {
        abort_unless($r->user()?->can('students.update'), 403);
        abort_unless($document->student_id === $student->id, 404);

        $label = StudentDocumentService::DOC_TYPES[$document->doc_type]['label'] ?? $document->doc_type;
        $svc->removeDocument($document, $r->user()->id);

        return back()->with('status', "{$label} removed.");
    }

    public function verifyDocument(Request $r, Student $student, StudentDocument $document, StudentDocumentService $svc)
    {
        abort_unless($svc->canVerify($r->user()), 403, 'Only authorized administrators can verify student documents.');
        abort_unless($document->student_id === $student->id, 404);

        $v = $r->validate([
            'verification_status' => ['required', Rule::in(array_keys(StudentDocumentService::DOC_STATUSES))],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $svc->verifyDocument($document, $v['verification_status'], $v['remarks'] ?? null, $r->user()->id);

        return back()->with('status', 'Document verification updated.');
    }

    public function verifyRegistration(Request $r, Student $student, StudentDocumentService $svc)
    {
        abort_unless($svc->canVerify($r->user()), 403, 'Only authorized administrators can verify student registration.');

        $v = $r->validate([
            'registration_status' => ['required', Rule::in(array_keys(Student::REGISTRATION_STATUSES))],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $svc->updateRegistrationStatus($student, $v['registration_status'], $v['remarks'] ?? null, $r->user()->id);

        return back()->with('status', 'Overall student registration status updated.');
    }
}
