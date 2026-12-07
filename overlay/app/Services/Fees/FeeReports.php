<?php

namespace App\Services\Fees;

use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeWaiver;

/** অ্যাকাউন্ট্যান্টের রিপোর্ট: বকেয়ার তালিকা ও দৈনিক/সময়ভিত্তিক আদায়। */
class FeeReports
{
    public function __construct(private ?FeeService $fees = null)
    {
        $this->fees ??= new FeeService();
    }

    /**
     * বকেয়া তালিকা: শিক্ষার্থী অনুযায়ী গ্রুপ করা।
     *
     * @return array{rows: array<int, array<string, mixed>>, total_due: float, overdue_due: float, students: int, as_of: string}
     */
    public function dues(
        ?int $yearId = null,
        ?int $classId = null,
        ?int $sectionId = null,
        ?string $feeType = null,
        bool $overdueOnly = false,
        ?string $asOf = null,
        bool $includeLeft = false
    ): array {
        $asOf ??= today()->toDateString();
        $invoices = FeeInvoice::query()
            ->with(['enrollment.student', 'enrollment.section.schoolClass'])
            ->withSum('payments as paid_sum', 'amount')->withSum('waivers as waived_sum', 'amount')
            ->whereHas('enrollment', function ($e) use ($yearId, $classId, $sectionId, $includeLeft) {
                $e->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
                    ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                    ->when($classId, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('school_class_id', $classId)))
                    ->when(! $includeLeft, fn ($q) => $q->whereHas('student', fn ($s) => $s->where('status', 'active')));
            })
            ->when($feeType, fn ($q) => $q->where('fee_type', $feeType))
            ->orderBy('due_date')->orderBy('id')->get();

        $byEnrollment = [];
        foreach ($invoices as $inv) {
            $sum = $this->fees->summary($inv, $asOf);
            if ($sum['due'] <= 0.004 || ($overdueOnly && ! $sum['overdue'])) {
                continue;
            }
            $e = $inv->enrollment;
            $row = $byEnrollment[$e->id] ?? [
                'enrollment' => $e, 'student' => $e->student, 'class' => $e->section->schoolClass->name, 'section' => $e->section->name,
                'level' => (int) $e->section->schoolClass->numeric_level, 'roll' => (int) $e->roll_no,
                'invoices' => [], 'total_due' => 0.0, 'overdue_due' => 0.0, 'oldest_due' => $inv->due_date->toDateString(),
            ];
            $row['invoices'][] = ['invoice' => $inv, 'sum' => $sum];
            $row['total_due'] = round($row['total_due'] + $sum['due'], 2);
            if ($sum['overdue']) {
                $row['overdue_due'] = round($row['overdue_due'] + $sum['due'], 2);
            }
            $byEnrollment[$e->id] = $row;
        }

        $rows = array_values($byEnrollment);
        usort($rows, fn ($a, $b) => [$a['level'], $a['section'], $a['roll']] <=> [$b['level'], $b['section'], $b['roll']]);

        return [
            'rows' => $rows,
            'total_due' => round(array_sum(array_column($rows, 'total_due')), 2),
            'overdue_due' => round(array_sum(array_column($rows, 'overdue_due')), 2),
            'students' => count($rows),
            'as_of' => $asOf,
        ];
    }

    /**
     * আদায়ের রিপোর্ট (from..to তারিখ সহ)।
     *
     * @return array{payments: \Illuminate\Support\Collection, total: float, count: int, by_type: array<string, float>, by_method: array<string, float>, by_user: array<string, float>, by_day: array<string, float>, waived_total: float, from: string, to: string}
     */
    public function collection(string $from, string $to, ?int $receivedBy = null): array
    {
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $payments = FeePayment::query()
            ->with(['invoice.enrollment.student', 'invoice.enrollment.section.schoolClass', 'receiver'])
            ->whereBetween('paid_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->when($receivedBy, fn ($q) => $q->where('received_by', $receivedBy))
            ->orderBy('paid_at')->orderBy('id')->get();

        $byType = $byMethod = $byUser = $byDay = [];
        foreach ($payments as $p) {
            $type = FeeType::label($p->invoice->fee_type);
            $method = $p->methodLabel();
            $user = $p->receiver->name ?? 'Unknown';
            $day = $p->paid_at->toDateString();
            $byType[$type] = round(($byType[$type] ?? 0) + (float) $p->amount, 2);
            $byMethod[$method] = round(($byMethod[$method] ?? 0) + (float) $p->amount, 2);
            $byUser[$user] = round(($byUser[$user] ?? 0) + (float) $p->amount, 2);
            $byDay[$day] = round(($byDay[$day] ?? 0) + (float) $p->amount, 2);
        }
        ksort($byDay);
        arsort($byType);
        arsort($byMethod);

        return [
            'payments' => $payments,
            'total' => round((float) $payments->sum('amount'), 2),
            'count' => $payments->count(),
            'by_type' => $byType, 'by_method' => $byMethod, 'by_user' => $byUser, 'by_day' => $byDay,
            'waived_total' => round((float) FeeWaiver::query()->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->sum('amount'), 2),
            'from' => $from, 'to' => $to,
        ];
    }

    /** Excel-এ ঠিকমতো খুলতে UTF-8 BOM সহ CSV টেক্সট */
    public static function csv(array $header, array $rows): string
    {
        $h = fopen('php://temp', 'r+');
        fputcsv($h, $header);
        foreach ($rows as $r) {
            fputcsv($h, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $r));   // CSV-ফর্মুলা ইনজেকশন ঠেকাতে
        }
        rewind($h);
        $out = "\xEF\xBB\xBF" . stream_get_contents($h);
        fclose($h);

        return $out;
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    public static function duesCsv(array $report): array
    {
        $rows = [];
        foreach ($report['rows'] as $r) {
            foreach ($r['invoices'] as $i) {
                $rows[] = [
                    $r['student']->uid, $r['student']->name, $r['class'] . ' - ' . $r['section'], $r['roll'], $r['student']->guardian_phone,
                    $i['invoice']->title, $i['invoice']->due_date->toDateString(), number_format($i['invoice']->amount, 2, '.', ''),
                    number_format($i['sum']['late_fee'], 2, '.', ''), number_format($i['sum']['due'], 2, '.', ''), $i['sum']['overdue'] ? 'Overdue' : 'Not yet due',
                ];
            }
        }

        return [['Student ID', 'Name', 'Class', 'Roll', 'Guardian phone', 'Invoice', 'Due date', 'Amount', 'Late fee', 'Balance due', 'Status'], $rows];
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    public static function collectionCsv(array $report): array
    {
        $rows = [];
        foreach ($report['payments'] as $p) {
            $e = $p->invoice->enrollment;
            $rows[] = [
                $p->receipt_no,
                $p->paid_at->format('Y-m-d H:i'),
                $e->student->uid,
                $e->student->name,
                $e->section->schoolClass->name . ' - ' . $e->section->name,
                $p->invoice->title,
                FeeType::label($p->invoice->fee_type),
                number_format($p->amount, 2, '.', ''),
                $p->methodLabel(),
                $p->received_account ?? '',
                $p->transaction_ref ?? '',
                $p->receiver->name ?? '',
                $p->note,
            ];
        }

        return [[
            'Receipt', 'Date/time', 'Student ID', 'Name', 'Class', 'Invoice', 'Fee type', 'Amount',
            'Method', 'Received account', 'Transaction ref', 'Received by', 'Note',
        ], $rows];
    }
}
