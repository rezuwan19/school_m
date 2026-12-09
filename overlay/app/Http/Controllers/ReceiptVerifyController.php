<?php

namespace App\Http\Controllers;

use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Setting;
use App\Services\Fees\FeeService;
use App\Support\QrSvg;
use App\Support\ReceiptConfig;
use App\Support\SchoolTime;
use App\Support\SimpleReceiptPdf;
use Illuminate\Http\Request;

class ReceiptVerifyController extends Controller
{
    public function show(Request $r, string $receiptNo, FeeService $svc)
    {
        $data = $this->loadReceiptData($receiptNo, (string) $r->query('sig', ''), $svc);

        return view('fees.verify', $data);
    }

    public function pdf(Request $r, string $receiptNo, FeeService $svc)
    {
        $data = $this->loadReceiptData($receiptNo, (string) $r->query('sig', ''), $svc);

        $p = $data['p'];
        $st = $data['student'];
        $enr = $data['enrollment'];
        $rcv = $data['receiver'];
        $tz = SchoolTime::timezone();
        $paidLocal = $p->paid_at ? $p->paid_at->copy()->setTimezone($tz) : null;

        $items = [];
        foreach ($data['rows'] as $row) {
            $pay = $row['payment'];
            $sum = $row['summary'];
            $items[] = [
                'title' => (string) ($pay->invoice?->title ?? 'Fee'),
                'type' => (string) ($pay->invoice?->typeLabel() ?? ''),
                'paid' => number_format((float) $pay->amount, 2),
                'due' => number_format((float) ($sum['due'] ?? 0), 2),
            ];
        }

        $showContact = ReceiptConfig::isVisible('receipt.show_school_contact');
        $showAdm = ReceiptConfig::isVisible('receipt.show_admission_no');
        $showYear = ReceiptConfig::isVisible('receipt.show_academic_year');
        $showParents = ReceiptConfig::isVisible('receipt.show_parents');
        $showMobile = ReceiptConfig::isVisible('receipt.show_guardian_mobile');
        $showOverallDue = ReceiptConfig::isVisible('receipt.show_overall_due');
        $showPayAcc = ReceiptConfig::isVisible('receipt.show_payment_account');
        $collector = ReceiptConfig::collectorDetails($rcv);
        $showReceiver = ReceiptConfig::isVisible('receipt.show_receiver_details');
        $collectorIdParts = array_filter([
            ReceiptConfig::isVisible('receipt.show_collector_employee_no') ? ($collector['employee_no'] ? 'Emp: ' . $collector['employee_no'] : null) : null,
            ReceiptConfig::isVisible('receipt.show_collector_uid') ? $collector['uid'] : null,
            ReceiptConfig::isVisible('receipt.show_collector_email') ? $collector['email'] : null,
            ReceiptConfig::isVisible('receipt.show_collector_phone') ? $collector['phone'] : null,
        ]);

        $binary = SimpleReceiptPdf::render([
            'school_name' => ReceiptConfig::isVisible('receipt.show_school_name') ? (string) Setting::get('school.name', 'School') : '',
            'school_address' => $showContact ? trim((string) Setting::get('school.address', '')) : null,
            'school_phone' => $showContact ? trim((string) Setting::get('school.phone', '')) : null,
            'receipt_no' => ReceiptConfig::isVisible('receipt.show_receipt_no') ? $data['receiptNo'] : '',
            'date_time' => ReceiptConfig::isVisible('receipt.show_payment_datetime') ? (($paidLocal ? $paidLocal->format('d M Y') : '-') . ' ' . SchoolTime::fmt($p->paid_at)) : '',
            'student_name' => ReceiptConfig::isVisible('receipt.show_student_name') ? (string) ($st?->name ?? '-') : '',
            'student_uid' => ReceiptConfig::isVisible('receipt.show_student_uid') ? (string) ($st?->uid ?? '-') : '',
            'admission_no' => $showAdm ? ($st?->admission_no ?: null) : null,
            'academic_year' => $showYear ? ($enr?->academicYear?->name ?: null) : null,
            'class_section' => ReceiptConfig::isVisible('receipt.show_class_roll') ? (string) ($enr?->section?->label() ?? '-') : '',
            'roll_no' => ReceiptConfig::isVisible('receipt.show_class_roll') ? (string) ($enr?->roll_no ?? '-') : '',
            'father_name' => $showParents ? ($st?->father_name ?: '-') : null,
            'mother_name' => $showParents ? ($st?->mother_name ?: '-') : null,
            'guardian_mobile' => $showMobile ? ($st?->guardian_phone ?: $st?->father_mobile ?: '-') : null,
            'items' => ReceiptConfig::isVisible('receipt.show_fee_items') ? $items : [],
            'total_paid' => number_format((float) $data['grandTotal'], 2),
            'bill_due' => ReceiptConfig::isVisible('receipt.show_bill_due') ? number_format((float) $data['totalRemaining'], 2) : '0.00',
            'overall_due' => $showOverallDue ? number_format((float) $data['studentOverallDue'], 2) : null,
            'method' => $showPayAcc ? $p->methodLabel() : null,
            'received_account' => $showPayAcc ? ($p->received_account ?: ($p->method === 'cash' ? 'Cash Counter' : '-')) : null,
            'payer_phone' => ReceiptConfig::isVisible('receipt.show_payer_phone') ? ($p->payer_phone ?: null) : null,
            'transaction_ref' => ReceiptConfig::isVisible('receipt.show_transaction_ref') ? ($p->transaction_ref ?: null) : null,
            'note' => ReceiptConfig::isVisible('receipt.show_payment_note') ? ($p->note ?: null) : null,
            'receiver_name' => ($showReceiver && ReceiptConfig::isVisible('receipt.show_collector_name')) ? $collector['name'] : null,
            'receiver_role' => ($showReceiver && ReceiptConfig::isVisible('receipt.show_collector_role')) ? $collector['role'] : null,
            'receiver_id' => ($showReceiver && $collectorIdParts !== []) ? implode(' | ', $collectorIdParts) : null,
            'verify_url' => $data['verifyUrl'],
            'footer_note' => ReceiptConfig::isVisible('receipt.show_footer_note') ? ReceiptConfig::footerNote() : '',
        ]);

        $safeNo = preg_replace('/[^A-Za-z0-9\-_]/', '', $data['receiptNo']) ?: 'receipt';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Receipt-' . $safeNo . '.pdf"',
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadReceiptData(string $receiptNo, string $sig, FeeService $svc): array
    {
        $cleanNo = strtoupper(trim($receiptNo));
        abort_unless($cleanNo !== '' && ReceiptConfig::isValidSignature($cleanNo, $sig), 403, 'Invalid or expired receipt verification signature.');

        $items = FeePayment::with([
            'invoice.enrollment.student',
            'invoice.enrollment.section.schoolClass',
            'invoice.enrollment.academicYear',
            'invoice.enrollment.studyGroup',
            'receiver.roles',
            'receiver.teacher',
        ])
            ->where('batch_no', $cleanNo)
            ->orWhere('receipt_no', $cleanNo)
            ->orderBy('id')
            ->get();

        abort_if($items->isEmpty(), 404, 'Receipt not found.');

        $rows = $items->map(fn ($item) => [
            'payment' => $item,
            'summary' => $svc->summary($item->invoice),
        ]);

        $first = $items->first();
        $enrollment = $first->invoice?->enrollment;
        $student = $enrollment?->student;
        $grandTotal = round((float) $items->sum('amount'), 2);
        $totalRemaining = round($rows->sum(fn ($r) => (float) ($r['summary']['due'] ?? 0)), 2);

        $studentOverallDue = $totalRemaining;
        if ($enrollment) {
            $openInvoices = FeeInvoice::withSum('payments as paid_sum', 'amount')
                ->withSum('waivers as waived_sum', 'amount')
                ->where('enrollment_id', $enrollment->id)
                ->get();
            $studentOverallDue = round($openInvoices->sum(fn ($inv) => (float) $svc->summary($inv)['due']), 2);
        }

        $canonicalNo = (string) ($first->batch_no ?? $first->receipt_no);
        $verifyUrl = ReceiptConfig::verificationUrl($canonicalNo, false);
        $pdfUrl = ReceiptConfig::verificationUrl($canonicalNo, true);

        return [
            'p' => $first,
            'receiptNo' => $canonicalNo,
            'rows' => $rows,
            'grandTotal' => $grandTotal,
            'totalRemaining' => $totalRemaining,
            'studentOverallDue' => $studentOverallDue,
            'student' => $student,
            'enrollment' => $enrollment,
            'receiver' => $first->receiver,
            'verifyUrl' => $verifyUrl,
            'pdfUrl' => $pdfUrl,
            'qrSvg' => QrSvg::render(ReceiptConfig::qrTargetUrl($canonicalNo), 110),
            'sig' => ReceiptConfig::signatureFor($canonicalNo),
        ];
    }
}
