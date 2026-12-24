<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\TeacherProfileUpdateRequest;
use App\Services\Attendance\HolidayCalendar;
use App\Services\Domain\PersonRegistry;
use App\Services\Staff\StaffRoleService;
use App\Services\Teachers\TeacherDocumentService;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeacherController extends Controller
{
    public const DEFAULT_FALLBACK_PASSWORD = '12345678';
    public function index(Request $r, StaffRoleService $roleSvc)
    {
        $roleSvc->ensureDefaultStaffRoles();
        $year = AcademicYear::current();
        $group = $r->string('group')->toString() ?: 'all';
        $q = trim((string) $r->query('q', ''));

        $subjectMap = collect();
        if ($year) {
            $subjectMap = DB::table('class_subject_teacher')
                ->where('academic_year_id', $year->id)
                ->join('subjects', 'subjects.id', '=', 'class_subject_teacher.subject_id')
                ->join('sections', 'sections.id', '=', 'class_subject_teacher.section_id')
                ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
                ->get([
                    'class_subject_teacher.teacher_id',
                    'subjects.name as subject',
                    'school_classes.name as class',
                    'sections.name as section',
                ])
                ->groupBy('teacher_id');
        }

        $baseQuery = fn () => Teacher::query()
            ->whereDoesntHave('user.roles', fn ($rq) => $rq->whereIn('name', StaffRoleService::EXCLUDED_FROM_STAFF));

        $query = $baseQuery()
            ->with(['user.roles', 'sectionsHeaded.schoolClass', 'primarySubject'])
            ->when($group === 'head_teacher', fn ($q) => $q->whereHas('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->when($group === 'assistant_teacher', fn ($q) => $q->whereHas('user.roles', fn ($rq) => $rq->where('name', 'teacher')))
            ->when($group === 'class_teacher', fn ($q) => $q->whereHas('sectionsHeaded'))
            ->when($group === 'subject_teacher' && $year, fn ($q) => $q->whereIn('id', $subjectMap->keys()->all()))
            ->when($group === 'general_staff', fn ($q) => $q->where(function ($sq) {
                $sq->where('staff_category', 'staff')
                    ->orWhereHas('user.roles', fn ($rq) => $rq->whereNotIn('name', array_merge(StaffRoleService::EXCLUDED_FROM_STAFF, ['head_teacher', 'teacher'])));
            }))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';
                $query->where(function ($sub) use ($like) {
                    $sub->where('uid', 'like', $like)
                        ->orWhere('employee_no', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('designation', 'like', $like)
                        ->orWhereHas('user', function ($uq) use ($like) {
                            $uq->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        });
                });
            })
            ->orderByDesc('id');

        $counts = [
            'active' => $baseQuery()->where('status', 'active')->count(),
            'head' => $baseQuery()->where('status', 'active')->whereHas('user.roles', fn ($rq) => $rq->where('name', 'head_teacher'))->count(),
            'assistant' => $baseQuery()->where('status', 'active')->whereHas('user.roles', fn ($rq) => $rq->where('name', 'teacher'))->count(),
            'class' => $baseQuery()->where('status', 'active')->whereHas('sectionsHeaded')->count(),
            'general' => $baseQuery()->where('status', 'active')->where(function ($sq) {
                $sq->where('staff_category', 'staff')
                    ->orWhereHas('user.roles', fn ($rq) => $rq->whereNotIn('name', array_merge(StaffRoleService::EXCLUDED_FROM_STAFF, ['head_teacher', 'teacher'])));
            })->count(),
        ];

        $pendingProfileTeacherIds = TeacherProfileUpdateRequest::query()
            ->where('status', 'pending')
            ->pluck('teacher_id')
            ->unique()
            ->all();

        return view('teachers.index', [
            'teachers' => $query->simplePaginate(30)->withQueryString(),
            'subjectMap' => $subjectMap,
            'group' => $group,
            'q' => $q,
            'counts' => $counts,
            'year' => $year,
            'roleSvc' => $roleSvc,
            'canManageRoles' => $r->user()?->hasAnyRole(['super_admin', 'principal']) ?? false,
            'pendingProfileTeacherIds' => $pendingProfileTeacherIds,
        ]);
    }

    public function create(Request $r, StaffRoleService $roleSvc)
    {
        $canAppointHead = $r->user()->hasAnyRole(['super_admin', 'principal']);

        return view('teachers.create', [
            'teacher' => null,
            'canAppointHead' => $canAppointHead,
            'roleOptions' => $roleSvc->staffRoleOptions($canAppointHead),
            'subjects' => Subject::orderBy('name')->get(),
            'sections' => Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values(),
            'docTypes' => TeacherDocumentService::DOC_TYPES,
            'existingDocs' => collect(),
        ]);
    }

    public function store(Request $r, PersonRegistry $reg, TeacherDocumentService $docSvc, StaffRoleService $roleSvc)
    {
        $canAppointHead = $r->user()->hasAnyRole(['super_admin', 'principal']);
        $v = $r->validate($this->teacherRules(null, true, $roleSvc));

        $requestedRole = $v['role'] ?? 'teacher';
        if ($requestedRole === 'head_teacher' && ! $canAppointHead) {
            $role = 'teacher';
        } elseif (in_array($requestedRole, $roleSvc->allowedStaffRoleKeys(), true)) {
            $role = $requestedRole;
        } else {
            $role = 'teacher';
        }

        $isTeaching = $roleSvc->isTeachingRole($role);
        $label = $roleSvc->roleLabel($role);
        $designation = ! empty($v['designation']) ? $v['designation'] : $label;

        $teacherData = $this->extractTeacherAttributes($r, $v);
        $teacherData['designation'] = $designation;
        $teacherData['staff_category'] = $isTeaching ? 'teacher' : 'staff';
        if (! $isTeaching) {
            $teacherData['primary_subject_id'] = null;
            $teacherData['specialist_note'] = null;
        }

        $wasAutoPassword = empty($v['password']);
        $plainPassword = ! $wasAutoPassword
            ? (string) $v['password']
            : $this->defaultPasswordForPhone($v['phone'] ?? null);

        [$user, $t] = $reg->hireTeacher(
            [
                'name' => $v['name'],
                'email' => ! empty($v['email']) ? trim((string) $v['email']) : $this->generatePlaceholderEmail($v['name'], $v['employee_no']),
                'password' => $plainPassword,
                'phone' => $v['phone'] ?? null,
            ],
            $teacherData,
            $r->user()->id
        );
        $user->assignRole($role);

        if ($isTeaching && ! empty($v['class_teacher_section_id'])) {
            Section::whereKey((int) $v['class_teacher_section_id'])->update(['class_teacher_id' => $t->id]);
        }

        $this->syncUploadedDocuments($r, $t, $docSvc);
        AuditLog::record('teacher.created', $t, null, ['uid' => $t->uid, 'role' => $role, 'auto_password' => $wasAutoPassword], $r->user()->id);

        $redirect = redirect()->route('teachers.show', $t->uid)
            ->with('status', "{$label} added to Staff. Permanent ID: {$t->uid}");

        if ($wasAutoPassword) {
            $redirect->with('generated_credentials', [
                'title' => 'Staff created without password — Temporary Login Password Generated',
                'name' => $user->name,
                'uid' => $t->uid,
                'employee_no' => $t->employee_no,
                'email' => $user->email,
                'phone' => $t->phone,
                'password' => $plainPassword,
            ]);
        }

        return $redirect;
    }

    public function edit(Request $r, Teacher $teacher, StaffRoleService $roleSvc)
    {
        $canAppointHead = $r->user()->hasAnyRole(['super_admin', 'principal']);

        return view('teachers.edit', [
            'teacher' => $teacher->load(['user.roles', 'sectionsHeaded']),
            'canAppointHead' => $canAppointHead,
            'roleOptions' => $roleSvc->staffRoleOptions($canAppointHead),
            'subjects' => Subject::orderBy('name')->get(),
            'sections' => Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values(),
            'docTypes' => TeacherDocumentService::DOC_TYPES,
            'existingDocs' => $teacher->documents()->get()->keyBy('doc_type'),
        ]);
    }

    public function update(Request $r, Teacher $teacher, TeacherDocumentService $docSvc, StaffRoleService $roleSvc)
    {
        $v = $r->validate($this->teacherRules($teacher, false, $roleSvc));
        $attrs = $this->extractTeacherAttributes($r, $v);

        DB::transaction(function () use ($r, $teacher, $v, $attrs, $docSvc) {
            $before = [
                'uid' => $teacher->uid,
                'name' => $teacher->user?->name,
                'email' => $teacher->user?->email,
                'phone' => $teacher->phone,
                'designation' => $teacher->designation,
                'staff_category' => $teacher->staff_category,
            ];

            if ($teacher->user) {
                $userUpdates = [
                    'name' => $v['name'],
                    'email' => $v['email'],
                    'phone' => $v['phone'] ?? null,
                ];
                if (! empty($v['password'])) {
                    if ($teacher->user->hasRole('head_teacher') && ! $r->user()->hasAnyRole(['super_admin', 'principal']) && (int) $teacher->user_id !== (int) $r->user()->id) {
                        abort(403, 'Only Super Admin or Principal can change Headmaster password.');
                    }
                    $userUpdates['password'] = (string) $v['password'];
                }
                $teacher->user->update($userUpdates);
            }

            $teacher->update($attrs);

            if ($teacher->isTeachingStaff() && ! empty($v['class_teacher_section_id'])) {
                Section::whereKey((int) $v['class_teacher_section_id'])->update(['class_teacher_id' => $teacher->id]);
            }

            if (! empty($v['remove_documents']) && is_array($v['remove_documents'])) {
                foreach ($v['remove_documents'] as $docType) {
                    $doc = $teacher->documents()->where('doc_type', $docType)->first();
                    if ($doc) {
                        $docSvc->removeDocument($doc, $r->user()->id);
                    }
                }
            }

            $this->syncUploadedDocuments($r, $teacher, $docSvc);

            AuditLog::record(
                'teacher.updated',
                $teacher,
                $before,
                [
                    'uid' => $teacher->uid,
                    'name' => $v['name'],
                    'email' => $v['email'],
                    'phone' => $teacher->phone,
                    'designation' => $teacher->designation,
                    'staff_category' => $teacher->staff_category,
                ],
                $r->user()->id,
                $r->ip(),
                "Updated staff profile {$teacher->uid} ({$v['name']})"
            );
        });

        return redirect()->route('teachers.show', $teacher->uid)->with('status', 'Staff information updated.');
    }

    public function show(Request $r, Teacher $teacher, TeacherDocumentService $docSvc, StaffRoleService $roleSvc)
    {
        $year = AcademicYear::current();
        $assignments = DB::table('class_subject_teacher')->where('teacher_id', $teacher->id)
            ->join('subjects', 'subjects.id', '=', 'class_subject_teacher.subject_id')
            ->join('sections', 'sections.id', '=', 'class_subject_teacher.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
            ->join('academic_years', 'academic_years.id', '=', 'class_subject_teacher.academic_year_id')
            ->orderByDesc('academic_years.starts_on')
            ->orderBy('school_classes.numeric_level')
            ->orderBy('sections.name')
            ->orderBy('subjects.code')
            ->get([
                'class_subject_teacher.id as id',
                'academic_years.name as year',
                'school_classes.name as class',
                'sections.name as section',
                'subjects.name as subject',
                'subjects.code as subject_code',
                'subjects.pair_key as pair_key',
            ]);

        $assignedPairs = $year
            ? DB::table('class_subject_teacher')
                ->where('teacher_id', $teacher->id)
                ->where('academic_year_id', $year->id)
                ->get(['section_id', 'subject_id'])
                ->map(fn ($x) => $x->section_id . ':' . $x->subject_id)
                ->all()
            : [];

        $canSensitive = $docSvc->canViewSensitive($r->user());

        $canAppointHead = $r->user()->hasAnyRole(['super_admin', 'principal']);
        $pendingProfileRequest = $r->user()->hasAnyRole(['super_admin', 'principal', 'head_teacher'])
            ? TeacherProfileUpdateRequest::query()
                ->where('teacher_id', $teacher->id)
                ->where('status', 'pending')
                ->latest('id')
                ->first()
            : null;

        // Monthly date-by-date attendance history (visible to Super Admin, Principal & Headmaster)
        $attendanceHistory = null;
        if ($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']) && ! $teacher->isAttendanceExempt()) {
            $attMonth = trim((string) $r->query('att_month', today()->format('Y-m')));
            if (! preg_match('/^\d{4}-\d{2}$/', $attMonth)) {
                $attMonth = today()->format('Y-m');
            }
            $mStart = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $attMonth . '-01')->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            $todayStr = today()->toDateString();

            $recs = Attendance::query()
                ->with('shift')
                ->where('person_type', 'teacher')
                ->where('person_id', $teacher->id)
                ->whereBetween('attendance_date', [$mStart->toDateString(), $mEnd->toDateString()])
                ->get()
                ->keyBy(fn ($a) => $a->attendance_date->toDateString());

            $leaveDates = TeacherLeave::query()
                ->where('teacher_id', $teacher->id)
                ->whereBetween('leave_date', [$mStart->toDateString(), $mEnd->toDateString()])
                ->pluck('leave_type', 'leave_date')
                ->mapWithKeys(fn ($type, $d) => [substr((string) $d, 0, 10) => $type]);

            $cal = new HolidayCalendar();
            $days = [];
            $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'holiday' => 0, 'incomplete_punch' => 0, 'attended' => 0];

            $cursor = $mStart->copy();
            while ($cursor->lte($mEnd)) {
                $dStr = $cursor->toDateString();
                $rec = $recs->get($dStr);
                $hol = $cal->forDate($dStr);
                $leaveType = $leaveDates->get($dStr);

                if ($dStr > $todayStr && ! $rec && ! $leaveType) {
                    $cursor->addDay();
                    continue;
                }

                if ($rec) {
                    $status = $rec->status;
                } elseif ($leaveType) {
                    $status = 'leave';
                } elseif ($hol) {
                    $status = 'holiday';
                } else {
                    $status = 'absent';
                }

                if (isset($counts[$status])) {
                    $counts[$status]++;
                }
                if (in_array($status, ['present', 'late', 'half_day', 'incomplete_punch'], true)) {
                    $counts['attended']++;
                }

                $days[] = [
                    'date' => $dStr,
                    'day' => $cursor->format('D'),
                    'status' => $status,
                    'check_in' => $rec?->check_in_at ? SchoolTime::fmt($rec->check_in_at) : null,
                    'check_out' => $rec?->check_out_at ? SchoolTime::fmt($rec->check_out_at) : null,
                    'late_minutes' => (int) ($rec?->late_minutes ?? 0),
                    'early_leave_minutes' => (int) ($rec?->early_leave_minutes ?? 0),
                    'source' => $rec?->source ?? ($leaveType ? 'leave:' . $leaveType : ($hol ? $hol['title'] : '-')),
                    'holiday_title' => $hol['title'] ?? null,
                ];

                $cursor->addDay();
            }

            $attendanceHistory = [
                'month' => $attMonth,
                'month_label' => $mStart->format('F Y'),
                'counts' => $counts,
                'days' => array_reverse($days),
            ];
        }

        return view('teachers.show', [
            'teacher' => $teacher->load(['user.roles', 'documents', 'primarySubject']),
            'events' => $teacher->events()->get(),
            'assignments' => $assignments,
            'assignedPairs' => $assignedPairs,
            'headed' => $teacher->sectionsHeaded()->with('schoolClass')->get(),
            'year' => $year,
            'sections' => Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values(),
            'subjects' => Subject::orderBy('pair_key')->orderBy('code')->orderBy('name')->get(),
            'canAppointHead' => $canAppointHead,
            'roleSvc' => $roleSvc,
            'roleOptions' => $roleSvc->staffRoleOptions($canAppointHead),
            'canSensitive' => $canSensitive,
            'docTypes' => TeacherDocumentService::DOC_TYPES,
            'documentsByType' => $teacher->documents->keyBy('doc_type'),
            'pendingProfileRequest' => $pendingProfileRequest,
            'attendanceHistory' => $attendanceHistory,
        ]);
    }

    public function resetPassword(Request $r, Teacher $teacher)
    {
        $actor = $r->user();
        $targetUser = $teacher->user;

        if ($targetUser) {
            if ($targetUser->hasAnyRole(['super_admin', 'principal']) && ! $actor->hasRole('super_admin')) {
                abort(403, 'Only Super Admin can reset leadership passwords.');
            }
            if ($targetUser->hasRole('head_teacher') && ! $actor->hasAnyRole(['super_admin', 'principal']) && (int) $targetUser->id !== (int) $actor->id) {
                abort(403, 'Only Super Admin or Principal can reset Headmaster password.');
            }
        }

        $mode = (string) $r->input('mode', 'custom');
        if ($mode === 'default') {
            $plainPassword = $this->defaultPasswordForPhone($teacher->phone ?: $targetUser?->phone);
        } elseif ($mode === 'auto') {
            $plainPassword = $this->generateTemporaryPassword();
        } else {
            $v = $r->validate([
                'new_password' => ['required', 'string', 'min:8', 'max:100'],
            ]);
            $plainPassword = (string) $v['new_password'];
        }

        if (! $targetUser) {
            $targetUser = \App\Models\User::create([
                'name' => 'Staff ' . $teacher->employee_no,
                'email' => $this->generatePlaceholderEmail('staff', $teacher->employee_no),
                'phone' => $teacher->phone,
                'password' => $plainPassword,
                'is_active' => $teacher->status === 'active',
            ]);
            $targetUser->assignRole($teacher->staff_category === 'staff' ? 'peon' : 'teacher');
            $teacher->update(['user_id' => $targetUser->id]);
        } else {
            $targetUser->update([
                'password' => $plainPassword,
                'is_active' => $teacher->status === 'active',
            ]);
        }

        AuditLog::record(
            'teacher.password_reset',
            $teacher,
            null,
            [
                'uid' => $teacher->uid,
                'email' => $targetUser->email,
                'mode' => $mode,
            ],
            $actor->id,
            $r->ip(),
            ($mode === 'auto' ? 'Generated temporary password' : 'Set new password') . " for {$teacher->uid} ({$targetUser->name})"
        );

        return redirect()->route('teachers.show', $teacher->uid)
            ->with('status', "Password updated for {$targetUser->name}. Share the login details below.")
            ->with('generated_credentials', [
                'title' => match ($mode) {
                    'default' => 'Password Reset to Default (Mobile Number / 12345678)',
                    'auto' => 'New Temporary Password Generated (Forgot Password Reset)',
                    default => 'New Password Set by Admin',
                },
                'name' => $targetUser->name,
                'uid' => $teacher->uid,
                'employee_no' => $teacher->employee_no,
                'email' => $targetUser->email,
                'phone' => $teacher->phone,
                'password' => $plainPassword,
            ]);
    }

    public function setRole(Request $r, Teacher $teacher, StaffRoleService $roleSvc)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal']), 403);
        $v = $r->validate(['role' => ['required', Rule::in($roleSvc->allowedStaffRoleKeys())]]);

        $role = $v['role'];
        $previousRoles = $teacher->user ? $teacher->user->getRoleNames()->all() : [];
        if ($teacher->user) {
            $teacher->user->syncRoles([$role]);
        }
        $teacher->update(['staff_category' => $roleSvc->isTeachingRole($role) ? 'teacher' : 'staff']);

        AuditLog::record(
            'teacher.role_changed',
            $teacher,
            ['roles' => $previousRoles],
            ['roles' => [$role], 'staff_category' => $teacher->staff_category],
            $r->user()->id,
            $r->ip(),
            "Changed role of {$teacher->uid} ({$teacher->user?->name}) to {$role}"
        );

        return back()->with('status', 'Updated staff role to ' . $roleSvc->roleLabel($role) . '.');
    }

    public function storeRole(Request $r, StaffRoleService $roleSvc)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal']), 403);

        $v = $r->validate([
            'display_label' => ['required', 'string', 'max:80'],
            'subtitle' => ['nullable', 'string', 'max:180'],
        ]);

        $role = $roleSvc->createCustomRole($v['display_label'], $v['subtitle'] ?? null);

        return back()->with('status', "New staff role '{$role->display_label}' created and ready to assign.");
    }

    public function setAttendanceScope(Request $r, Teacher $teacher)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);
        $allow = $r->boolean('can_take_all_attendance');
        $teacher->update(['can_take_all_attendance' => $allow]);

        return back()->with('status', $allow
            ? 'Delegated all-student attendance permission to this teacher.'
            : 'Restricted teacher attendance to their assigned Class Teacher section(s) only.');
    }

    public function setScannerAccess(Request $r, Teacher $teacher)
    {
        abort_unless($r->user()?->hasRole('super_admin'), 403, 'Only Super Admin can grant Attendance Scanner access.');
        abort_unless($teacher->user !== null, 404);

        $allow = $r->boolean('allow_scanner');
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'attendance.scan', 'guard_name' => 'web']);

        if ($allow) {
            $teacher->user->givePermissionTo('attendance.scan');
        } else {
            $teacher->user->revokePermissionTo('attendance.scan');
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::record(
            'teacher.scanner_access_updated',
            $teacher,
            null,
            ['uid' => $teacher->uid, 'allow_scanner' => $allow],
            $r->user()->id,
            $r->ip(),
            ($allow ? 'Granted' : 'Revoked') . " Attendance Scanner access for {$teacher->uid} ({$teacher->user->name})"
        );

        return back()->with('status', $allow
            ? "Authorized {$teacher->user->name} to operate the Attendance Scanner (/attendance/scan)."
            : "Removed Attendance Scanner access from {$teacher->user->name}.");
    }

    public function setAttendancePrintAccess(Request $r, Teacher $teacher)
    {
        abort_unless(
            $r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']),
            403,
            'Only Super Admin, Principal, or Headmaster can delegate Attendance PDF Print access.'
        );
        abort_unless($teacher->user !== null, 404);

        $allow = $r->boolean('allow_attendance_print');
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'attendance.print', 'guard_name' => 'web']);

        if ($allow) {
            $teacher->user->givePermissionTo('attendance.print');
        } else {
            $teacher->user->revokePermissionTo('attendance.print');
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::record(
            'teacher.attendance_print_access_updated',
            $teacher,
            null,
            ['uid' => $teacher->uid, 'allow_attendance_print' => $allow],
            $r->user()->id,
            $r->ip(),
            ($allow ? 'Granted' : 'Revoked') . " Attendance PDF Print access for {$teacher->uid} ({$teacher->user->name})"
        );

        return back()->with('status', $allow
            ? "Authorized {$teacher->user->name} to print & download Daily/Monthly Attendance PDFs (/attendance/print)."
            : "Removed Attendance PDF Print access from {$teacher->user->name}.");
    }

    public function headSection(Request $r, Teacher $teacher)
    {
        $v = $r->validate(['section_id' => 'required|exists:sections,id']);
        Section::whereKey($v['section_id'])->update(['class_teacher_id' => $teacher->id]);

        return back()->with('status', 'Class head assigned.');
    }

    public function assignSubject(Request $r, Teacher $teacher)
    {
        $year = AcademicYear::current();
        if (! $year) {
            return back()->withErrors(['assign' => 'Create an academic year first.']);
        }

        $pairs = [];

        if ($r->has('groups') && is_array($r->input('groups'))) {
            $r->validate([
                'groups' => 'required|array|min:1',
                'groups.*.section_ids' => 'nullable|array',
                'groups.*.section_ids.*' => 'integer|exists:sections,id',
                'groups.*.subject_ids' => 'nullable|array',
                'groups.*.subject_ids.*' => 'integer|exists:subjects,id',
            ]);
            foreach ($r->input('groups', []) as $g) {
                $secs = array_map('intval', $g['section_ids'] ?? []);
                $subs = array_map('intval', $g['subject_ids'] ?? []);
                foreach ($secs as $secId) {
                    foreach ($subs as $subId) {
                        $pairs[$secId . ':' . $subId] = [$secId, $subId];
                    }
                }
            }
        } elseif ($r->has('section_ids') || $r->has('subject_ids')) {
            $v = $r->validate([
                'section_ids' => 'required|array|min:1',
                'section_ids.*' => 'integer|exists:sections,id',
                'subject_ids' => 'required|array|min:1',
                'subject_ids.*' => 'integer|exists:subjects,id',
            ]);
            foreach ($v['section_ids'] as $secId) {
                foreach ($v['subject_ids'] as $subId) {
                    $pairs[(int) $secId . ':' . (int) $subId] = [(int) $secId, (int) $subId];
                }
            }
        } else {
            $v = $r->validate(['section_id' => 'required|exists:sections,id', 'subject_id' => 'required|exists:subjects,id']);
            $pairs[(int) $v['section_id'] . ':' . (int) $v['subject_id']] = [(int) $v['section_id'], (int) $v['subject_id']];
        }

        if ($pairs === []) {
            return back()->withErrors(['assign' => 'Select at least one class/section and at least one subject.']);
        }

        DB::transaction(function () use ($pairs, $year, $teacher) {
            $now = now();
            foreach ($pairs as [$secId, $subId]) {
                $key = ['academic_year_id' => $year->id, 'section_id' => $secId, 'subject_id' => $subId];
                if (DB::table('class_subject_teacher')->where($key)->exists()) {
                    DB::table('class_subject_teacher')->where($key)->update(['teacher_id' => $teacher->id, 'updated_at' => $now]);
                } else {
                    DB::table('class_subject_teacher')->insert($key + ['teacher_id' => $teacher->id, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        });

        $count = count($pairs);

        return back()->with('status', "Assigned {$count} class-subject item(s) to {$teacher->user?->name}.");
    }

    public function removeSubject(Teacher $teacher, int $assignment)
    {
        DB::table('class_subject_teacher')
            ->where('id', $assignment)
            ->where('teacher_id', $teacher->id)
            ->delete();

        return back()->with('status', 'Subject assignment removed.');
    }

    public function storeSubject(Request $r)
    {
        $v = $r->validate([
            'name' => 'required|string|max:80',
            'code' => 'nullable|string|max:16',
            'paper_mode' => 'required|in:single,both',
            'kind' => 'nullable|in:mandatory,choice,assess',
            'board_cq' => 'nullable|numeric|min:0|max:200',
            'board_mcq' => 'nullable|numeric|min:0|max:200',
            'board_practical' => 'nullable|numeric|min:0|max:200',
        ]);

        $baseName = trim($v['name']);
        $baseCode = trim((string) ($v['code'] ?? ''));
        $kind = $v['kind'] ?? 'choice';
        $cq = (float) ($v['board_cq'] ?? 70);
        $mcq = (float) ($v['board_mcq'] ?? 30);
        $pr = (float) ($v['board_practical'] ?? 0);

        if ($v['paper_mode'] === 'both') {
            $pairKey = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $baseName));
            foreach ([['I', '1'], ['II', '2']] as [$roman, $num]) {
                $subName = "{$baseName} - {$roman}";
                $subCode = $baseCode !== '' ? "{$baseCode}-{$num}" : null;
                Subject::firstOrCreate(
                    ['name' => $subName],
                    ['code' => $subCode, 'kind' => $kind, 'pair_key' => $pairKey, 'board_cq' => $cq, 'board_mcq' => $mcq, 'board_practical' => $pr]
                );
            }

            return back()->with('status', "Created 1st Paper & 2nd Paper for {$baseName}.");
        }

        Subject::firstOrCreate(
            ['name' => $baseName],
            ['code' => $baseCode !== '' ? $baseCode : null, 'kind' => $kind, 'board_cq' => $cq, 'board_mcq' => $mcq, 'board_practical' => $pr]
        );

        return back()->with('status', "Subject '{$baseName}' added.");
    }

    public function left(Request $r, Teacher $teacher, PersonRegistry $reg)
    {
        $reg->markLeft($teacher, $r->input('left_on') ?: null, $r->input('reason'), $r->user()->id);

        return back()->with('status', 'Teacher marked as "Left"; login disabled. The ID and history are kept.');
    }

    public function readmit(Request $r, Teacher $teacher, PersonRegistry $reg)
    {
        $reg->readmit($teacher, $r->user()->id);

        return back()->with('status', 'Teacher re-activated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function teacherRules(?Teacher $existing, bool $isCreate, StaffRoleService $roleSvc): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => [$isCreate ? 'nullable' : 'required', 'email', Rule::unique('users', 'email')->ignore($existing?->user_id)],
            'password' => ['nullable', 'string', 'min:8'],
            'employee_no' => ['required', 'string', 'max:30', Rule::unique('teachers', 'employee_no')->ignore($existing?->id)],
            'designation' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64'],
            'joined_on' => ['nullable', 'date'],
            'role' => ['nullable', Rule::in($roleSvc->allowedStaffRoleKeys())],
            'primary_subject_id' => ['nullable', 'exists:subjects,id'],
            'specialist_note' => ['nullable', 'string', 'max:120'],
            'class_teacher_section_id' => ['nullable', 'exists:sections,id'],

            'name_bn' => ['nullable', 'string', 'max:150'],
            'nid_no' => ['nullable', 'string', 'max:40'],
            'birth_certificate_no' => ['nullable', 'string', 'max:60'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'religion' => ['nullable', Rule::in(Student::RELIGIONS)],
            'blood_group' => ['nullable', Rule::in(Student::BLOOD_GROUPS)],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'marital_status' => ['nullable', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'qualification' => ['nullable', 'string', 'max:150'],

            'present_address' => ['nullable', 'array'],
            'present_address.division' => ['nullable', 'string', 'max:80'],
            'present_address.district' => ['nullable', 'string', 'max:80'],
            'present_address.upazila' => ['nullable', 'string', 'max:80'],
            'present_address.post_office' => ['nullable', 'string', 'max:80'],
            'present_address.village' => ['nullable', 'string', 'max:120'],
            'present_address.postal_code' => ['nullable', 'string', 'max:20'],
            'present_address.full_address' => ['nullable', 'string', 'max:255'],
            'permanent_same_as_present' => ['nullable', 'boolean'],
            'permanent_address' => ['nullable', 'array'],
            'permanent_address.division' => ['nullable', 'string', 'max:80'],
            'permanent_address.district' => ['nullable', 'string', 'max:80'],
            'permanent_address.upazila' => ['nullable', 'string', 'max:80'],
            'permanent_address.post_office' => ['nullable', 'string', 'max:80'],
            'permanent_address.village' => ['nullable', 'string', 'max:120'],
            'permanent_address.postal_code' => ['nullable', 'string', 'max:20'],
            'permanent_address.full_address' => ['nullable', 'string', 'max:255'],

            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:60'],
            'emergency_contact_mobile' => ['nullable', 'string', 'max:25'],
            'emergency_contact_alt_mobile' => ['nullable', 'string', 'max:25'],

            'documents' => ['nullable', 'array'],
            'documents.teacher_photo' => TeacherDocumentService::validationRulesFor('teacher_photo'),
            'documents.nid' => TeacherDocumentService::validationRulesFor('nid'),
            'documents.birth_certificate' => TeacherDocumentService::validationRulesFor('birth_certificate'),
            'documents.academic_certificate' => TeacherDocumentService::validationRulesFor('academic_certificate'),
            'remove_documents' => ['nullable', 'array'],
            'remove_documents.*' => ['string', 'max:40'],
        ];
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function extractTeacherAttributes(Request $r, array $v): array
    {
        $fields = [
            'employee_no', 'designation', 'phone', 'telegram_chat_id', 'joined_on', 'name_bn',
            'nid_no', 'birth_certificate_no', 'date_of_birth', 'gender',
            'religion', 'blood_group', 'father_name', 'mother_name',
            'marital_status', 'qualification', 'primary_subject_id', 'specialist_note',
            'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_mobile', 'emergency_contact_alt_mobile',
        ];

        $out = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $v)) {
                $out[$f] = ($v[$f] === '') ? null : $v[$f];
            }
        }

        if (is_array($v['present_address'] ?? null)) {
            $out['present_address'] = $this->cleanAddressArray($v['present_address']);
        }
        $same = $r->boolean('permanent_same_as_present');
        if ($r->exists('permanent_same_as_present') || is_array($v['permanent_address'] ?? null)) {
            $out['permanent_same_as_present'] = $same;
            if ($same) {
                $out['permanent_address'] = $out['present_address'] ?? null;
            } elseif (is_array($v['permanent_address'] ?? null)) {
                $out['permanent_address'] = $this->cleanAddressArray($v['permanent_address']);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return ?array<string, ?string>
     */
    private function cleanAddressArray(array $raw): ?array
    {
        $keys = ['division', 'district', 'upazila', 'post_office', 'village', 'postal_code', 'full_address'];
        $clean = [];
        $hasAny = false;
        foreach ($keys as $k) {
            $val = isset($raw[$k]) ? trim((string) $raw[$k]) : '';
            $clean[$k] = $val !== '' ? $val : null;
            if ($val !== '') {
                $hasAny = true;
            }
        }

        return $hasAny ? $clean : null;
    }

    private function defaultPasswordForPhone(?string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) === 13 && str_starts_with($digits, '8801')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0' . $digits;
        }

        return strlen($digits) >= 8 ? $digits : self::DEFAULT_FALLBACK_PASSWORD;
    }

    private function generateTemporaryPassword(): string
    {
        return 'Pass@' . random_int(1000, 9999);
    }

    private function generatePlaceholderEmail(string $name, string $employeeNo): string
    {
        $clean = strtolower(trim($name));
        $clean = (string) preg_replace('/^(md\.?|mst\.?)\s+/i', '', $clean);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '.', $clean), '.');
        $empSlug = trim((string) preg_replace('/[^a-z0-9]+/', '', strtolower($employeeNo)));
        if ($slug === '') {
            $slug = 'staff.' . ($empSlug !== '' ? $empSlug : random_int(1000, 9999));
        }

        $candidate = "{$slug}@school.local";
        if (! \App\Models\User::where('email', $candidate)->exists()) {
            return $candidate;
        }

        $fallback = "{$slug}." . ($empSlug !== '' ? $empSlug : random_int(100, 999)) . '@school.local';
        if (! \App\Models\User::where('email', $fallback)->exists()) {
            return $fallback;
        }

        return "{$slug}." . random_int(1000, 9999) . '@school.local';
    }

    private function syncUploadedDocuments(Request $r, Teacher $teacher, TeacherDocumentService $docSvc): void
    {
        $files = $r->file('documents', []);
        if (! is_array($files)) {
            return;
        }
        foreach (TeacherDocumentService::DOC_TYPES as $docType => $meta) {
            if (! empty($files[$docType])) {
                $docSvc->storeUpload($teacher, $docType, $files[$docType], $r->user()->id);
            }
        }
    }
}
