<?php

namespace App\Services\Exams;

use App\Models\AdmitCardOverride;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\FeeInvoice;
use App\Models\Student;
use App\Services\Fees\FeeService;

class AdmitCardService
{
    public function __construct(private readonly FeeService $fees)
    {
    }

    /**
     * Check whether a student is eligible to view and print the admit card for an exam.
     *
     * @return array{
     *   eligible: bool,
     *   reason: 'cleared'|'override_approved'|'dues_pending',
     *   total_due: float,
     *   exam_fee_due: float,
     *   unpaid_invoices: list<array{title: string, fee_type: string, due: float}>,
     *   override: ?AdmitCardOverride
     * }
     */
    public function eligibility(Student $student, Exam $exam): array
    {
        $enrollmentIds = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $exam->academic_year_id)
            ->pluck('id');

        $invoices = $enrollmentIds->isEmpty()
            ? collect()
            : FeeInvoice::query()
                ->withSum('payments as paid_sum', 'amount')
                ->withSum('waivers as waived_sum', 'amount')
                ->whereIn('enrollment_id', $enrollmentIds)
                ->get();

        $totalDue = 0.0;
        $examFeeDue = 0.0;
        $unpaid = [];
        $examPeriod = 'exam-' . $exam->id;

        foreach ($invoices as $inv) {
            $due = (float) ($this->fees->summary($inv)['due'] ?? 0.0);
            if ($due > 0.005) {
                $totalDue = round($totalDue + $due, 2);
                if ($inv->fee_type === 'exam' && ($inv->period === $examPeriod || str_contains(mb_strtolower($inv->title), mb_strtolower($exam->name)))) {
                    $examFeeDue = round($examFeeDue + $due, 2);
                }
                $unpaid[] = [
                    'title' => $inv->title,
                    'fee_type' => $inv->fee_type,
                    'due' => $due,
                ];
            }
        }

        $override = AdmitCardOverride::query()
            ->where('student_id', $student->id)
            ->where('exam_id', $exam->id)
            ->first();

        if ($totalDue <= 0.005) {
            return [
                'eligible' => true,
                'reason' => 'cleared',
                'total_due' => 0.0,
                'exam_fee_due' => 0.0,
                'unpaid_invoices' => [],
                'override' => $override,
            ];
        }

        if ($override && $override->status === 'approved') {
            return [
                'eligible' => true,
                'reason' => 'override_approved',
                'total_due' => $totalDue,
                'exam_fee_due' => $examFeeDue,
                'unpaid_invoices' => $unpaid,
                'override' => $override,
            ];
        }

        return [
            'eligible' => false,
            'reason' => 'dues_pending',
            'total_due' => $totalDue,
            'exam_fee_due' => $examFeeDue,
            'unpaid_invoices' => $unpaid,
            'override' => $override,
        ];
    }
}
