<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\Fees\FeeReports;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use App\Support\QrSvg;
use App\Support\ReceiptConfig;
use DomainException;
use Illuminate\Http\Request;

class FeeController extends Controller
{
    private function year(Request $r): ?AcademicYear
    {
        $id = $r->query('year', $r->input('year_id'));

        return ($id ? AcademicYear::find($id) : null) ?? AcademicYear::current();
    }

    private function classes()
    {
        return SchoolClass::orderBy('numeric_level')->get();
    }

    public function index(Request $r)
    {
        $today = FeePayment::with(['invoice.enrollment.student', 'receiver'])->whereDate('paid_at', today()->toDateString())->orderByDesc('id')->get();

        return view('fees.index', [
            'sections' => Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values(),
            'year' => AcademicYear::current(),
            'today' => $today,
        ]);
    }

    // ------------------------------------------------------------ fee structure (per class)

    public function structure(Request $r, FeeService $svc)
    {
        $year = $this->year($r);

        return view('fees.structure', [
            'years' => AcademicYear::orderByDesc('starts_on')->get(),
            'year' => $year,
            'classes' => $this->classes(),
            'map' => $year ? $svc->structureMap($year->id) : [],
            'types' => FeeType::UI_STRUCTURED,
            'structureLabels' => FeeType::structureLabels(),
        ]);
    }

    public function saveStructure(Request $r, FeeService $svc)
    {
        $v = $r->validate(['year_id' => 'required|exists:academic_years,id', 'amounts' => 'required|array', 'amounts.*' => 'array']);
        try {
            $svc->saveStructure((int) $v['year_id'], $v['amounts']);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amounts' => $e->getMessage()]);
        }

        return redirect()->route('fees.structure', ['year' => $v['year_id']])->with('status', 'Fee structure saved.');
    }

    public function copyStructure(Request $r, FeeService $svc)
    {
        $v = $r->validate(['year_id' => 'required|exists:academic_years,id', 'from_year_id' => 'required|exists:academic_years,id']);
        try {
            $n = $svc->copyStructure((int) $v['from_year_id'], (int) $v['year_id']);
        } catch (DomainException $e) {
            return back()->withErrors(['copy' => $e->getMessage()]);
        }

        return redirect()->route('fees.structure', ['year' => $v['year_id']])->with('status', "{$n} fee amount(s) copied. Existing amounts were not changed.");
    }

    // ------------------------------------------------------------ generate invoices

    public function generateForm(Request $r)
    {
        $year = $this->year($r);

        return view('fees.generate', [
            'year' => $year,
            'classes' => $this->classes(),
            'dueDay' => max(1, min(28, (int) \App\Models\Setting::get('fees.monthly_due_day', '10'))),
        ]);
    }

    public function generate(Request $r, FeeService $svc)
    {
        $v = $r->validate([
            'type' => 'required|in:monthly,coaching,school_coaching,exam,session',
            'year_id' => 'required|exists:academic_years,id',
            'class_id' => 'nullable|exists:school_classes,id',
            'due_date' => 'required|date',
            'month' => 'nullable|required_if:type,monthly,coaching,school_coaching|regex:/^\d{4}-\d{2}$/',
            'exam_name' => 'nullable|required_if:type,exam|string|max:80',
        ]);
        $year = (int) $v['year_id'];
        $class = ($v['class_id'] ?? null) ? (int) $v['class_id'] : null;
        $preview = $r->boolean('preview');
        $by = $r->user()->id;

        try {
            $res = match ($v['type']) {
                'monthly' => $svc->generateMonthly($year, $v['month'], $v['due_date'], $class, null, $by, $preview),
                'coaching' => $svc->generateCoaching($year, $v['month'], $v['due_date'], $class, null, $by, $preview),
                'school_coaching' => $svc->generateSchoolAndCoaching($year, $v['month'], $v['due_date'], $class, null, $by, $preview),
                'exam' => $svc->generateExam($year, $v['exam_name'], $v['due_date'], $class, null, $by, $preview),
                'session' => $svc->generateSession($year, $v['due_date'], $class, null, $by, $preview),
            };
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['generate' => $e->getMessage()]);
        }

        $msg = ($preview ? 'PREVIEW (nothing was created): would create ' : 'Created ') . "{$res['created']} invoice(s), total ৳ " . number_format($res['amount'], 2)
            . ". Already existed: {$res['skipped']}. No fee set for their class: {$res['no_fee']}.";

        return back()->withInput()->with('status', $msg);
    }

    // ------------------------------------------------------------ single / section invoices (custom)

    public function bulk(Request $r, FeeService $svc)
    {
        $v = $r->validate(['section_id' => 'required|exists:sections,id', 'title' => 'required|string|max:150', 'amount' => 'required|numeric|min:1', 'due_date' => 'required|date']);
        $year = AcademicYear::current();
        $n = $svc->bulkInvoices((int) $v['section_id'], $year->id, $v['title'], (float) $v['amount'], $v['due_date'], $r->user()->id);

        return back()->with('status', "{$n} custom invoice(s) created.");
    }

    public function storeInvoice(Request $r, FeeService $svc)
    {
        $v = $r->validate(['enrollment_id' => 'required|exists:enrollments,id', 'title' => 'required|string|max:150', 'amount' => 'required|numeric|min:1', 'due_date' => 'required|date']);
        $svc->createInvoice(Enrollment::findOrFail($v['enrollment_id']), $v['title'], (float) $v['amount'], $v['due_date'], $r->user()->id);

        return back()->with('status', 'Custom invoice created.');
    }

    // ------------------------------------------------------------ collect / batch collect / waive / receipt / slip

    public function collect(Request $r, FeeInvoice $invoice, FeeService $svc)
    {
        $v = $r->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['nullable', 'in:cash,bkash,nagad,rocket,bank'],
            'received_account' => ['nullable', 'string', 'max:120'],
            'transaction_ref' => ['nullable', 'string', 'max:100'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $first = $svc->collect(
                $invoice,
                (float) $v['amount'],
                $r->user()->id,
                $v['note'] ?? null,
                $v['method'] ?? 'cash',
                $v['received_account'] ?? null,
                $v['transaction_ref'] ?? null,
                $v['payer_phone'] ?? null
            );
        } catch (DomainException $e) {
            return back()->withErrors(['collect' => $e->getMessage()]);
        }

        if ($r->boolean('print_now')) {
            return redirect()->route('fees.receipt', ['payment' => $first->id, 'autoprint' => 1]);
        }

        $invoice->loadMissing('enrollment.student');
        $student = $invoice->enrollment?->student;
        $totalAmount = (float) $first->amount;

        return back()
            ->with('status', "Payment received. Receipt: {$first->receipt_no}")
            ->with('receipt', $first->id)
            ->with('prompt_print_receipt', [
                'payment_id' => $first->id,
                'receipt_no' => $first->batch_no ?? $first->receipt_no,
                'amount' => round($totalAmount, 2),
                'method' => $first->methodLabel(),
                'received_account' => $first->received_account,
                'student_name' => $student?->name,
                'print_url' => route('fees.receipt', ['payment' => $first->id, 'autoprint' => 1]),
                'view_url' => route('fees.receipt', $first),
            ]);
    }

    public function collectBatch(Request $r, FeeService $svc)
    {
        $v = $r->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['integer', 'exists:fee_invoices,id'],
            'amounts' => ['required', 'array'],
            'method' => ['nullable', 'in:cash,bkash,nagad,rocket,bank'],
            'received_account' => ['nullable', 'string', 'max:120'],
            'transaction_ref' => ['nullable', 'string', 'max:100'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $items = [];
        foreach ($v['selected'] as $invId) {
            $amt = $v['amounts'][$invId] ?? null;
            if ($amt === null || ! is_numeric($amt)) {
                return back()->withErrors(['collect' => 'Enter a valid amount for every selected fee item.']);
            }
            $items[] = ['invoice_id' => (int) $invId, 'amount' => (float) $amt];
        }

        try {
            $payments = $svc->collectBatch(
                $items,
                $r->user()->id,
                $v['note'] ?? null,
                $v['method'] ?? 'cash',
                $v['received_account'] ?? null,
                $v['transaction_ref'] ?? null,
                $v['payer_phone'] ?? null
            );
        } catch (DomainException $e) {
            return back()->withErrors(['collect' => $e->getMessage()]);
        }

        $first = $payments[0];
        $totalAmount = array_sum(array_map(fn ($p) => (float) $p->amount, $payments));

        if ($r->boolean('print_now')) {
            return redirect()->route('fees.receipt', ['payment' => $first->id, 'autoprint' => 1]);
        }

        $first->loadMissing('invoice.enrollment.student');
        $student = $first->invoice?->enrollment?->student;

        return back()
            ->with(
                'status',
                count($payments) . ' fee item(s) collected (৳ ' . number_format($totalAmount, 2) . "). Receipt: {$first->receipt_no}"
            )
            ->with('receipt', $first->id)
            ->with('prompt_print_receipt', [
                'payment_id' => $first->id,
                'receipt_no' => $first->batch_no ?? $first->receipt_no,
                'amount' => round((float) $totalAmount, 2),
                'method' => $first->methodLabel(),
                'received_account' => $first->received_account,
                'student_name' => $student?->name,
                'print_url' => route('fees.receipt', ['payment' => $first->id, 'autoprint' => 1]),
                'view_url' => route('fees.receipt', $first),
            ]);
    }

    public function waive(Request $r, FeeInvoice $invoice, FeeService $svc)
    {
        $v = $r->validate(['amount' => 'required|numeric|min:0.01', 'reason' => 'required|string|max:200']);
        try {
            $svc->waive($invoice, (float) $v['amount'], $v['reason'], $r->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['waive' => $e->getMessage()]);
        }

        return back()->with('status', 'Waiver approved.');
    }

    public function receipt(FeePayment $payment, FeeService $svc)
    {
        $relations = [
            'invoice.enrollment.student',
            'invoice.enrollment.section.schoolClass',
            'invoice.enrollment.academicYear',
            'invoice.enrollment.studyGroup',
            'receiver.roles',
            'receiver.teacher',
        ];

        $items = $payment->batch_no
            ? FeePayment::with($relations)
                ->where('batch_no', $payment->batch_no)
                ->orderBy('id')
                ->get()
            : collect([$payment->load($relations)]);

        $first = $items->first();
        $rows = $items->map(fn ($item) => [
            'payment' => $item,
            'summary' => $svc->summary($item->invoice),
        ]);

        $grandTotal = round((float) $items->sum('amount'), 2);
        $totalInvoiceAmount = round((float) $items->sum(fn ($item) => (float) ($item->invoice?->amount ?? 0)), 2);
        $totalWaived = round((float) $rows->sum(fn ($r) => (float) ($r['summary']['waived'] ?? 0)), 2);
        $totalLateFee = round((float) $rows->sum(fn ($r) => (float) ($r['summary']['late_fee'] ?? 0)), 2);

        $enrollment = $first->invoice?->enrollment;
        $student = $enrollment?->student;

        $studentOverallDue = 0.0;
        $targetEnrollment = $student?->currentEnrollment() ?? $enrollment;
        if ($targetEnrollment) {
            $openInvoices = FeeInvoice::query()
                ->where('enrollment_id', $targetEnrollment->id)
                ->withSum('payments as paid_sum', 'amount')
                ->withSum('waivers as waived_sum', 'amount')
                ->get();

            foreach ($openInvoices as $inv) {
                $due = (float) ($svc->summary($inv)['due'] ?? 0);
                if ($due > 0.004) {
                    $studentOverallDue += $due;
                }
            }
            $studentOverallDue = round($studentOverallDue, 2);
        }

        $canonicalNo = (string) ($first->batch_no ?? $first->receipt_no);
        $qrTargetUrl = ReceiptConfig::qrTargetUrl($canonicalNo);
        $verifyUrl = ReceiptConfig::verificationUrl($canonicalNo, false);
        $pdfUrl = ReceiptConfig::verificationUrl($canonicalNo, true);

        return view('fees.receipt', [
            'p' => $first,
            'rows' => $rows,
            'summary' => $rows->first()['summary'],
            'grandTotal' => $grandTotal,
            'totalInvoiceAmount' => $totalInvoiceAmount,
            'totalWaived' => $totalWaived,
            'totalLateFee' => $totalLateFee,
            'student' => $student,
            'enrollment' => $enrollment,
            'receiver' => $first->receiver,
            'studentOverallDue' => $studentOverallDue,
            'autoprint' => request()->boolean('autoprint'),
            'qrTargetUrl' => $qrTargetUrl,
            'verifyUrl' => $verifyUrl,
            'pdfUrl' => $pdfUrl,
            'qrSvg' => QrSvg::render($qrTargetUrl, 108),
        ]);
    }

    public function printSlip(Request $r, Student $student, FeeService $svc)
    {
        $ids = array_map('intval', (array) $r->query('invoices', []));
        $invoices = FeeInvoice::query()
            ->with(['enrollment.section.schoolClass', 'enrollment.academicYear'])
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id))
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('due_date')
            ->get();

        $rows = $invoices->map(fn ($inv) => ['invoice' => $inv, 'sum' => $svc->summary($inv)])
            ->filter(fn ($row) => $ids !== [] || $row['sum']['due'] > 0.004)
            ->values();

        return view('fees.slip', [
            'student' => $student,
            'enrollment' => $student->currentEnrollment(),
            'rows' => $rows,
            'totalDue' => round($rows->sum(fn ($r) => $r['sum']['due']), 2),
        ]);
    }

    // ------------------------------------------------------------ reports

    public function dues(Request $r, FeeReports $reports)
    {
        $v = $r->validate([
            'year' => 'nullable|exists:academic_years,id', 'class_id' => 'nullable|exists:school_classes,id',
            'type' => 'nullable|in:monthly,coaching,admission,exam,session,other', 'as_of' => 'nullable|date',
        ]);
        $year = $this->year($r);
        $rep = $reports->dues(
            $year?->id, ($v['class_id'] ?? null) ? (int) $v['class_id'] : null, null, $v['type'] ?? null,
            $r->boolean('overdue'), $v['as_of'] ?? null, $r->boolean('left')
        );

        if ($r->query('format') === 'csv') {
            [$h, $rows] = FeeReports::duesCsv($rep);

            return response(FeeReports::csv($h, $rows), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="dues-' . $rep['as_of'] . '.csv"',
            ]);
        }

        return view('fees.dues', [
            'rep' => $rep, 'years' => AcademicYear::orderByDesc('starts_on')->get(), 'year' => $year, 'classes' => $this->classes(),
            'f' => ['class_id' => $v['class_id'] ?? '', 'type' => $v['type'] ?? '', 'overdue' => $r->boolean('overdue'), 'left' => $r->boolean('left')],
        ]);
    }

    public function collection(Request $r, FeeReports $reports)
    {
        $v = $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'by' => 'nullable|exists:users,id']);
        $from = $v['from'] ?? today()->toDateString();
        $to = $v['to'] ?? $from;
        $rep = $reports->collection($from, $to, ($v['by'] ?? null) ? (int) $v['by'] : null);

        if ($r->query('format') === 'csv') {
            [$h, $rows] = FeeReports::collectionCsv($rep);

            return response(FeeReports::csv($h, $rows), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="collection-' . $rep['from'] . '_' . $rep['to'] . '.csv"',
            ]);
        }

        $collectors = User::query()->whereIn('id', FeePayment::query()->whereNotNull('received_by')->distinct()->pluck('received_by'))->orderBy('name')->get();

        return view('fees.collection', ['rep' => $rep, 'collectors' => $collectors, 'by' => $v['by'] ?? '']);
    }
}
