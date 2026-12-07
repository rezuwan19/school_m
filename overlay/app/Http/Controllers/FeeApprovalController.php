<?php

namespace App\Http\Controllers;

use App\Models\AdmitCardOverride;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\OpeningDueRequest;
use App\Models\Student;
use App\Models\TeacherProfileUpdateRequest;
use App\Services\Exams\AdmitCardService;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use App\Services\Teachers\TeacherDocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeeApprovalController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        $isAccountant = $u->can('fees.collect') || $u->can('fees.invoice');
        $isHead = $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
        abort_unless($isAccountant || $isHead, 403);

        $openingRequests = OpeningDueRequest::with(['student', 'enrollment.section.schoolClass', 'submitter', 'accountant', 'headReviewer', 'feeInvoice'])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $admitOverrides = AdmitCardOverride::with(['student', 'exam', 'requester', 'reviewer'])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $exams = Exam::orderByDesc('id')->limit(20)->get();
        $students = Student::where('status', 'active')->orderBy('name')->limit(200)->get(['id', 'uid', 'name']);

        $staffProfileRequests = $isHead
            ? TeacherProfileUpdateRequest::with(['teacher.user', 'submitter', 'reviewer'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->limit(60)
                ->get()
            : collect();

        return view('fees.approvals', [
            'openingRequests' => $openingRequests,
            'admitOverrides' => $admitOverrides,
            'staffProfileRequests' => $staffProfileRequests,
            'teacherDocTypes' => TeacherDocumentService::DOC_TYPES,
            'exams' => $exams,
            'students' => $students,
            'isAccountant' => $isAccountant,
            'isHead' => $isHead,
        ]);
    }

    /** Accountant verifies old student's due and submits/resubmits to Head Sir. */
    public function accountantSubmitOpeningDue(Request $r, OpeningDueRequest $openingDue)
    {
        abort_unless($r->user()->can('fees.collect') || $r->user()->can('fees.invoice'), 403);
        abort_unless(in_array($openingDue->status, ['pending_accountant', 'changes_requested'], true), 422);

        $v = $r->validate([
            'accountant_verified_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'due_months' => ['nullable', 'integer', 'min:0', 'max:60'],
            'accountant_note' => ['nullable', 'string', 'max:500'],
        ]);

        $openingDue->update([
            'accountant_verified_amount' => round((float) $v['accountant_verified_amount'], 2),
            'due_months' => (int) ($v['due_months'] ?? $openingDue->due_months),
            'accountant_note' => $v['accountant_note'] ?? $openingDue->accountant_note,
            'accountant_id' => $r->user()->id,
            'accountant_submitted_at' => now(),
            'status' => 'pending_head',
        ]);

        AuditLog::record('opening_due.submitted_to_head', $openingDue, null, [
            'amount' => $openingDue->accountant_verified_amount,
            'months' => $openingDue->due_months,
        ], $r->user()->id);

        return back()->with('status', 'Opening due verified and submitted to Head Sir for approval.');
    }

    /** Head Sir approves (creating the actual FeeInvoice) or requests changes back to Accountant. */
    public function headReviewOpeningDue(Request $r, OpeningDueRequest $openingDue, FeeService $fees)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);
        abort_unless($openingDue->status === 'pending_head', 422);

        $v = $r->validate([
            'decision' => ['required', 'in:approve,request_changes'],
            'head_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        if ($v['decision'] === 'request_changes') {
            $openingDue->update([
                'status' => 'changes_requested',
                'head_remarks' => $v['head_remarks'] ?: 'Please re-verify the due amount.',
                'head_reviewed_by' => $r->user()->id,
                'head_reviewed_at' => now(),
            ]);

            AuditLog::record('opening_due.changes_requested', $openingDue, null, ['remarks' => $openingDue->head_remarks], $r->user()->id);

            return back()->with('status', 'Returned to Accountant with requested changes.');
        }

        DB::transaction(function () use ($r, $openingDue, $v, $fees) {
            $enrollment = $openingDue->enrollment ?? $openingDue->student?->currentEnrollment();
            $amount = (float) ($openingDue->accountant_verified_amount ?? $openingDue->estimated_amount);
            $months = (int) $openingDue->due_months;
            $title = $months > 0 ? "Previous Due ({$months} months)" : 'Previous / Opening Due';

            $invoice = null;
            if ($enrollment && $amount > 0) {
                $invoice = $fees->createInvoice(
                    $enrollment,
                    $title,
                    $amount,
                    today()->toDateString(),
                    $r->user()->id,
                    FeeType::OTHER,
                    'opening-due-' . $openingDue->id
                );
            }

            $openingDue->update([
                'status' => 'approved',
                'head_remarks' => $v['head_remarks'] ?? null,
                'head_reviewed_by' => $r->user()->id,
                'head_reviewed_at' => now(),
                'fee_invoice_id' => $invoice?->id,
            ]);

            AuditLog::record('opening_due.approved', $openingDue, null, [
                'fee_invoice_id' => $invoice?->id,
                'amount' => $amount,
            ], $r->user()->id);
        });

        return back()->with('status', 'Opening due approved and added to student fee ledger.');
    }

    /** Accountant requests Admit Card permission for a student who still has unpaid dues. */
    public function requestAdmitOverride(Request $r, AdmitCardService $admitSvc)
    {
        abort_unless($r->user()->can('fees.collect') || $r->user()->can('fees.invoice'), 403);

        $v = $r->validate([
            'student_id' => ['required', 'exists:students,id'],
            'exam_id' => ['required', 'exists:exams,id'],
            'request_reason' => ['required', 'string', 'max:500'],
        ]);

        $student = Student::findOrFail((int) $v['student_id']);
        $exam = Exam::findOrFail((int) $v['exam_id']);
        $elig = $admitSvc->eligibility($student, $exam);

        $override = AdmitCardOverride::updateOrCreate(
            ['student_id' => $student->id, 'exam_id' => $exam->id],
            [
                'requested_by' => $r->user()->id,
                'request_reason' => $v['request_reason'],
                'due_snapshot' => $elig['total_due'],
                'status' => 'pending',
                'reviewed_by' => null,
                'review_remarks' => null,
                'reviewed_at' => null,
            ]
        );

        AuditLog::record('admit_card_override.requested', $override, null, [
            'student_uid' => $student->uid,
            'exam_id' => $exam->id,
            'due' => $elig['total_due'],
        ], $r->user()->id);

        return back()->with('status', "Admit card override request sent to Headmaster/Principal for {$student->name}.");
    }

    /** Headmaster / Principal accepts or rejects an Admit Card Override Request. */
    public function reviewAdmitOverride(Request $r, AdmitCardOverride $override)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $override->update([
            'status' => $v['decision'],
            'reviewed_by' => $r->user()->id,
            'review_remarks' => $v['review_remarks'] ?? null,
            'reviewed_at' => now(),
        ]);

        AuditLog::record('admit_card_override.' . $v['decision'], $override, null, [
            'student_id' => $override->student_id,
            'exam_id' => $override->exam_id,
        ], $r->user()->id);

        return back()->with('status', 'Admit card override ' . $v['decision'] . '.');
    }
}
