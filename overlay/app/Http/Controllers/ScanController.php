<?php

namespace App\Http\Controllers;

use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Domain\ScanProfile;
use App\Services\Fees\FeeService;
use App\Services\Identity\UidGenerator;
use App\Support\ReceiptConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScanController extends Controller
{
    public function index()
    {
        return view('scan.index');
    }

    /** USB বারকোড রিডার কীবোর্ডের মতো আইডি বা মানি রিসিট কোড/QR টাইপ করে Enter দেয় */
    public function lookup(Request $r)
    {
        $raw = trim((string) $r->input('uid', ''));

        $p = UidGenerator::parse($raw);
        if ($p) {
            return redirect()->route('scan.show', $p['uid']);
        }

        $receiptCode = $this->extractReceiptCode($raw);
        if ($receiptCode !== null && $this->receiptExists($receiptCode)) {
            return redirect()->route('scan.show', $receiptCode);
        }

        return back()->withErrors(['uid' => 'Invalid ID or Money Receipt No. Scan a Student ID, Teacher ID, or Money Receipt barcode/QR.']);
    }

    public function show(Request $r, string $uid, ScanProfile $profile, FeeService $feeService)
    {
        $u = $r->user();
        $p = UidGenerator::parse($uid);

        if (! $p) {
            $receiptCode = $this->extractReceiptCode($uid);
            if ($receiptCode !== null) {
                $receiptView = $this->renderReceiptScan($u, $receiptCode, $feeService);
                if ($receiptView !== null) {
                    return $receiptView;
                }
            }

            abort(404);
        }

        if ($p['type'] === 'student') {
            $s = Student::query()->where('uid', $p['uid'])->first();
            if (! $s) {
                return redirect()->route('scan')->withErrors(['uid' => 'This ID is not in the system.']);
            }
            $result = $profile->forStudent($s, $u->getRoleNames()->all(), $u->teacher?->id);
            abort_if($result['sections'] === [], 403, 'You are not allowed to view this ID.');
            $this->audit($u->id, 'scan', 'student', $s->id);

            return view('scan.show', $result);
        }

        $t = Teacher::query()->with(['user', 'documents'])->where('uid', $p['uid'])->first();
        if (! $t) {
            return redirect()->route('scan')->withErrors(['uid' => 'This ID is not in the system.']);
        }
        abort_if(
            ! $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']) && (int) $t->user_id !== (int) $u->id,
            403,
            'You are not authorized to view another teacher\'s information.'
        );
        $this->audit($u->id, 'scan', 'teacher', $t->id);

        return view('scan.teacher', ['teacher' => $t, 'full' => $u->can('teachers.manage')]);
    }

    private function extractReceiptCode(string $raw): ?string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }

        // Handle full QR verification URL: https://domain/verify/receipt/B000042(/pdf)?sig=...
        if (preg_match('#/verify/receipt/([^/?\#]+)#i', $clean, $m)) {
            $code = strtoupper(trim(urldecode($m[1])));

            return $code !== '' ? $code : null;
        }

        // Direct barcode/text receipt number (e.g. B000042, RCP-2026-0001)
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_]{2,40}$/', $clean)) {
            return strtoupper($clean);
        }

        return null;
    }

    private function receiptExists(string $code): bool
    {
        return FeePayment::query()
            ->where('batch_no', $code)
            ->orWhere('receipt_no', $code)
            ->exists();
    }

    private function renderReceiptScan($user, string $code, FeeService $feeService)
    {
        $items = FeePayment::with([
            'invoice.enrollment.student',
            'invoice.enrollment.section.schoolClass',
            'invoice.enrollment.academicYear',
            'invoice.enrollment.studyGroup',
            'receiver.roles',
            'receiver.teacher',
        ])
            ->where('batch_no', $code)
            ->orWhere('receipt_no', $code)
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return null;
        }

        $first = $items->first();
        $rows = $items->map(fn ($item) => [
            'payment' => $item,
            'summary' => $feeService->summary($item->invoice),
        ]);

        $enrollment = $first->invoice?->enrollment;
        $student = $enrollment?->student;
        $grandTotal = round((float) $items->sum('amount'), 2);
        $totalRemaining = round($rows->sum(fn ($row) => (float) ($row['summary']['due'] ?? 0)), 2);

        $studentOverallDue = $totalRemaining;
        if ($enrollment) {
            $openInvoices = FeeInvoice::withSum('payments as paid_sum', 'amount')
                ->withSum('waivers as waived_sum', 'amount')
                ->where('enrollment_id', $enrollment->id)
                ->get();
            $studentOverallDue = round($openInvoices->sum(fn ($inv) => (float) $feeService->summary($inv)['due']), 2);
        }

        $canonicalNo = (string) ($first->batch_no ?? $first->receipt_no);
        $this->audit($user->id, 'scan_receipt', 'fee_payment', $first->id);

        return view('scan.receipt', [
            'p' => $first,
            'receiptNo' => $canonicalNo,
            'rows' => $rows,
            'grandTotal' => $grandTotal,
            'totalRemaining' => $totalRemaining,
            'studentOverallDue' => $studentOverallDue,
            'student' => $student,
            'enrollment' => $enrollment,
            'receiver' => $first->receiver,
            'collector' => ReceiptConfig::collectorDetails($first->receiver),
            'printUrl' => route('fees.receipt', $first->id),
            'pdfUrl' => ReceiptConfig::verificationUrl($canonicalNo, true),
        ]);
    }

    private function audit(int $userId, string $event, string $type, int $id): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $userId, 'event' => $event, 'auditable_type' => $type, 'auditable_id' => $id,
            'ip_address' => request()->ip(), 'created_at' => now(),
        ]);
    }
}
