<?php

namespace App\Http\Controllers;

use App\Models\FeePayment;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Staff\StaffRoleService;
use App\Support\ReceiptConfig;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UniversalSearchController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $scope = strtolower(trim((string) $request->query('scope', 'all')));
        if (! in_array($scope, ['all', 'teachers', 'students', 'receipts'], true)) {
            $scope = 'all';
        }

        $canSearchStudents = $user && $user->can('students.view');
        $canSearchTeachers = $user && ($user->can('teachers.manage') || $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']));
        $canSearchReceipts = $user && ($user->can('fees.collect') || $user->can('fees.invoice') || $user->can('scan.use') || $user->hasAnyRole(['super_admin', 'principal', 'head_teacher', 'accountant']));

        $teachers = collect();
        $students = collect();
        $receipts = collect();

        if ($q !== '') {
            $like = '%' . $q . '%';

            if ($canSearchTeachers && in_array($scope, ['all', 'teachers'], true)) {
                $teachers = Teacher::query()
                    ->with(['user.roles', 'primarySubject'])
                    ->whereDoesntHave('user.roles', fn ($rq) => $rq->whereIn('name', StaffRoleService::EXCLUDED_FROM_STAFF))
                    ->where(function ($sub) use ($like) {
                        $sub->where('uid', 'like', $like)
                            ->orWhere('employee_no', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('designation', 'like', $like)
                            ->orWhereHas('user', function ($uq) use ($like) {
                                $uq->where('name', 'like', $like)
                                    ->orWhere('email', 'like', $like);
                            });
                    })
                    ->orderBy('employee_no')
                    ->limit(30)
                    ->get();
            }

            if ($canSearchStudents && in_array($scope, ['all', 'students'], true)) {
                $students = Student::query()
                    ->with(['enrollments.section.schoolClass', 'enrollments.academicYear'])
                    ->where(function ($sub) use ($like) {
                        $sub->where('name', 'like', $like)
                            ->orWhere('name_bn', 'like', $like)
                            ->orWhere('uid', 'like', $like)
                            ->orWhere('admission_no', 'like', $like)
                            ->orWhere('guardian_phone', 'like', $like)
                            ->orWhere('father_mobile', 'like', $like)
                            ->orWhere('father_name', 'like', $like)
                            ->orWhere('birth_certificate_no', 'like', $like);
                    })
                    ->orderBy('name')
                    ->limit(30)
                    ->get();
            }

            if ($canSearchReceipts && in_array($scope, ['all', 'receipts'], true)) {
                $receipts = FeePayment::query()
                    ->with(['invoice.enrollment.student', 'receiver'])
                    ->where(function ($sub) use ($like) {
                        $sub->where('receipt_no', 'like', $like)
                            ->orWhere('batch_no', 'like', $like)
                            ->orWhere('transaction_ref', 'like', $like)
                            ->orWhere('payer_phone', 'like', $like)
                            ->orWhereHas('invoice', fn ($iq) => $iq->where('title', 'like', $like))
                            ->orWhereHas('invoice.enrollment.student', function ($sq) use ($like) {
                                $sq->where('name', 'like', $like)
                                    ->orWhere('uid', 'like', $like);
                            })
                            ->orWhereHas('receiver', fn ($rq) => $rq->where('name', 'like', $like));
                    })
                    ->orderByDesc('paid_at')
                    ->orderByDesc('id')
                    ->limit(30)
                    ->get();
            }
        } elseif ($canSearchReceipts && $scope === 'receipts') {
            // When user opens "Money Receipts" tab directly without typing, show latest 30 receipts
            $receipts = FeePayment::query()
                ->with(['invoice.enrollment.student', 'receiver'])
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->limit(30)
                ->get();
        }

        return view('search.index', [
            'q' => $q,
            'scope' => $scope,
            'teachers' => $teachers,
            'students' => $students,
            'receipts' => $receipts,
            'canSearchTeachers' => $canSearchTeachers,
            'canSearchStudents' => $canSearchStudents,
            'canSearchReceipts' => $canSearchReceipts,
            'receiptConfig' => ReceiptConfig::class,
        ]);
    }
}
