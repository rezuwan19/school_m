<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Teacher;
use App\Models\TeacherDocument;
use App\Services\Teachers\TeacherDocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TeacherDocumentController extends Controller
{
    public function show(Request $r, Teacher $teacher, TeacherDocument $document, TeacherDocumentService $svc)
    {
        abort_unless($document->teacher_id === $teacher->id, 404);
        $u = $r->user();
        abort_unless($u !== null, 403);

        $meta = TeacherDocumentService::DOC_TYPES[$document->doc_type] ?? ['sensitive' => true];
        if (! empty($meta['sensitive'])) {
            abort_unless($svc->canViewSensitive($u), 403, 'You are not authorized to access private teacher documents.');
            AuditLog::record('teacher_document.viewed', $document, null, [
                'teacher_uid' => $teacher->uid,
                'doc_type' => $document->doc_type,
            ], $u->id);
        } else {
            abort_unless(
                $u->can('teachers.manage') || $u->can('scan.use') || $u->can('attendance.scan') || (int) $teacher->user_id === (int) $u->id,
                403
            );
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

    public function store(Request $r, Teacher $teacher, TeacherDocumentService $svc)
    {
        abort_unless($r->user()?->can('teachers.manage'), 403);

        $docTypes = array_keys(TeacherDocumentService::DOC_TYPES);
        $r->validate([
            'doc_type' => ['required', Rule::in($docTypes)],
        ]);

        $docType = (string) $r->input('doc_type');
        $mimes = TeacherDocumentService::DOC_TYPES[$docType]['mimes'];
        $r->validate([
            'file' => ['required', 'file', "mimes:{$mimes}", 'max:5120'],
        ]);

        $svc->storeUpload($teacher, $docType, $r->file('file'), $r->user()->id);

        return back()->with('status', TeacherDocumentService::DOC_TYPES[$docType]['label'] . ' uploaded.');
    }

    public function destroy(Request $r, Teacher $teacher, TeacherDocument $document, TeacherDocumentService $svc)
    {
        abort_unless($r->user()?->can('teachers.manage'), 403);
        abort_unless($document->teacher_id === $teacher->id, 404);

        $label = TeacherDocumentService::DOC_TYPES[$document->doc_type]['label'] ?? $document->doc_type;
        $svc->removeDocument($document, $r->user()->id);

        return back()->with('status', "{$label} removed.");
    }
}
