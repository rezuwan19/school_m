<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\Domain\PersonRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherController extends Controller
{
    public function index(Request $r)
    {
        $year = AcademicYear::current();
        $group = $r->string('group')->toString() ?: 'all';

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

        $query = Teacher::with(['user.roles', 'sectionsHeaded.schoolClass'])
            ->when($group === 'head_teacher', fn ($q) => $q->whereHas('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->when($group === 'class_teacher', fn ($q) => $q->whereHas('sectionsHeaded'))
            ->when($group === 'subject_teacher' && $year, fn ($q) => $q->whereIn('id', $subjectMap->keys()->all()))
            ->orderByDesc('id');

        $counts = [
            'active' => Teacher::where('status', 'active')->count(),
            'head' => Teacher::where('status', 'active')->whereHas('user.roles', fn ($rq) => $rq->where('name', 'head_teacher'))->count(),
            'class' => Teacher::where('status', 'active')->whereHas('sectionsHeaded')->count(),
            'subject' => $year ? Teacher::where('status', 'active')->whereIn('id', $subjectMap->keys()->all())->count() : 0,
        ];

        return view('teachers.index', [
            'teachers' => $query->simplePaginate(30)->withQueryString(),
            'subjectMap' => $subjectMap,
            'group' => $group,
            'counts' => $counts,
            'year' => $year,
        ]);
    }

    public function create(Request $r)
    {
        return view('teachers.create', [
            'canAppointHead' => $r->user()->hasAnyRole(['super_admin', 'principal']),
        ]);
    }

    public function store(Request $r, PersonRegistry $reg)
    {
        $canAppointHead = $r->user()->hasAnyRole(['super_admin', 'principal']);
        $v = $r->validate([
            'name' => 'required|string|max:150', 'email' => 'required|email|unique:users,email', 'password' => 'required|string|min:8',
            'employee_no' => 'required|string|max:30|unique:teachers,employee_no', 'designation' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20', 'joined_on' => 'nullable|date',
            'role' => 'nullable|in:teacher,head_teacher',
        ]);

        $role = ($canAppointHead && ($v['role'] ?? 'teacher') === 'head_teacher') ? 'head_teacher' : 'teacher';
        $designation = $v['designation'] ?? ($role === 'head_teacher' ? 'Head Teacher (Headmaster)' : null);

        [$user, $t] = $reg->hireTeacher(
            ['name' => $v['name'], 'email' => $v['email'], 'password' => $v['password'], 'phone' => $v['phone'] ?? null],
            ['employee_no' => $v['employee_no'], 'designation' => $designation, 'phone' => $v['phone'] ?? null, 'joined_on' => $v['joined_on'] ?? null],
            $r->user()->id
        );
        $user->assignRole($role);

        $label = $role === 'head_teacher' ? 'Head Teacher' : 'Teacher';

        return redirect()->route('teachers.show', $t->uid)->with('status', "{$label} added. Permanent ID: {$t->uid}");
    }

    public function show(Request $r, Teacher $teacher)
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

        return view('teachers.show', [
            'teacher' => $teacher->load('user.roles'), 'events' => $teacher->events()->get(), 'assignments' => $assignments,
            'assignedPairs' => $assignedPairs,
            'headed' => $teacher->sectionsHeaded()->with('schoolClass')->get(), 'year' => $year,
            'sections' => Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values(),
            'subjects' => Subject::orderBy('pair_key')->orderBy('code')->orderBy('name')->get(),
            'canAppointHead' => $r->user()->hasAnyRole(['super_admin', 'principal']),
        ]);
    }

    public function setRole(Request $r, Teacher $teacher)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal']), 403);
        $v = $r->validate(['role' => 'required|in:teacher,head_teacher']);

        if ($teacher->user) {
            $teacher->user->syncRoles([$v['role']]);
        }

        return back()->with('status', $v['role'] === 'head_teacher' ? 'Appointed as Head Teacher (Headmaster).' : 'Updated role to Teacher.');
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
}
