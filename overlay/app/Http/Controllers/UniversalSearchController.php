<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Teacher;
use App\Services\Staff\StaffRoleService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UniversalSearchController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $scope = strtolower(trim((string) $request->query('scope', 'all')));
        if (! in_array($scope, ['all', 'teachers', 'students'], true)) {
            $scope = 'all';
        }

        $canSearchStudents = $user && $user->can('students.view');
        $canSearchTeachers = $user && ($user->can('teachers.manage') || $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']));

        $teachers = collect();
        $students = collect();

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
                            ->orWhere('birth_cert_no', 'like', $like);
                    })
                    ->orderBy('name')
                    ->limit(30)
                    ->get();
            }
        }

        return view('search.index', [
            'q' => $q,
            'scope' => $scope,
            'teachers' => $teachers,
            'students' => $students,
            'canSearchTeachers' => $canSearchTeachers,
            'canSearchStudents' => $canSearchStudents,
        ]);
    }
}
