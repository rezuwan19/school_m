<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\ClassRoutine;
use App\Models\Exam;
use App\Models\ExamRoutine;
use App\Models\SchoolClass;
use App\Models\SchoolHoliday;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\Attendance\HolidayCalendar;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoutineController extends Controller
{
    private function canManage(Request $r): bool
    {
        $u = $r->user();

        return $u !== null && ($u->hasAnyRole(['super_admin', 'principal', 'head_teacher']) || $u->can('management.settings'));
    }

    public function index(Request $r, HolidayCalendar $cal)
    {
        $tab = in_array($r->query('tab'), ['class', 'exam', 'holidays'], true) ? (string) $r->query('tab') : 'class';
        $year = AcademicYear::current() ?? AcademicYear::orderByDesc('starts_on')->first();
        $canManage = $this->canManage($r);

        $sections = Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values();
        $classes = SchoolClass::orderBy('numeric_level')->get();
        $subjects = Subject::orderBy('name')->get();
        $teachers = Teacher::with('user')->where('status', 'active')->get()->sortBy(fn ($t) => $t->user->name ?? '')->values();
        $exams = $year ? Exam::where('academic_year_id', $year->id)->orderByDesc('id')->get() : collect();

        // Class Routine filters: either by Section or by Teacher
        $viewMode = $r->query('view_mode') === 'teacher' ? 'teacher' : 'section';
        $selectedSection = $sections->firstWhere('id', (int) $r->query('section_id')) ?? $sections->first();
        $defaultTeacherId = $r->user()?->teacher?->id ?? $teachers->first()?->id ?? 0;
        $selectedTeacher = $teachers->firstWhere('id', (int) $r->query('teacher_id', $defaultTeacherId)) ?? $teachers->first();

        $classSlots = collect();
        if ($year) {
            $q = ClassRoutine::with(['subject', 'teacher.user', 'section.schoolClass'])
                ->where('academic_year_id', $year->id)
                ->orderBy('period_no')
                ->orderBy('start_time');
            if ($viewMode === 'teacher' && $selectedTeacher) {
                $q->where('teacher_id', $selectedTeacher->id);
            } elseif ($selectedSection) {
                $q->where('section_id', $selectedSection->id);
            }
            $classSlots = $q->get()->groupBy('day_of_week');
        }

        // Exam Routine filters
        $selectedExam = $exams->firstWhere('id', (int) $r->query('exam_id')) ?? $exams->first();
        $selectedClass = $classes->firstWhere('id', (int) $r->query('school_class_id')) ?? $classes->first();
        $examSlots = ($selectedExam && $selectedClass)
            ? ExamRoutine::with(['subject', 'schoolClass'])
                ->where('exam_id', $selectedExam->id)
                ->where('school_class_id', $selectedClass->id)
                ->orderBy('exam_date')
                ->orderBy('start_time')
                ->get()
            : collect();

        // Holiday & Govt. Calendar filters
        $calYear = (int) $r->query('cal_year', $year ? (int) substr((string) $year->starts_on?->format('Y'), 0, 4) ?: (int) date('Y') : (int) date('Y'));
        if ($calYear < 2000 || $calYear > 2100) {
            $calYear = (int) date('Y');
        }
        $holidays = SchoolHoliday::query()
            ->whereYear('holiday_date', $calYear)
            ->orderBy('holiday_date')
            ->get();

        return view('routines.index', [
            'tab' => $tab,
            'year' => $year,
            'canManage' => $canManage,
            'weekdays' => HolidayCalendar::WEEKDAYS,
            'weeklyDays' => $cal->weeklyDays(),
            'sections' => $sections,
            'classes' => $classes,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'exams' => $exams,
            'viewMode' => $viewMode,
            'selectedSection' => $selectedSection,
            'selectedTeacher' => $selectedTeacher,
            'classSlots' => $classSlots,
            'selectedExam' => $selectedExam,
            'selectedClass' => $selectedClass,
            'examSlots' => $examSlots,
            'calYear' => $calYear,
            'holidays' => $holidays,
            'holidayTypes' => HolidayCalendar::HOLIDAY_TYPES,
            'govtPresets' => HolidayCalendar::GOVERNMENT_PRESETS,
        ]);
    }

    public function storeClassSlot(Request $r)
    {
        abort_unless($this->canManage($r), 403);
        $year = AcademicYear::current() ?? AcademicYear::orderByDesc('starts_on')->firstOrFail();

        $v = $r->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'day_of_week' => ['required', Rule::in(array_keys(HolidayCalendar::WEEKDAYS))],
            'period_no' => ['required', 'integer', 'min:1', 'max:20'],
            'slot_type' => ['required', Rule::in(array_keys(ClassRoutine::SLOT_TYPES))],
            'start_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'end_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'custom_label' => ['nullable', 'string', 'max:120'],
            'teacher_id' => ['nullable', 'exists:teachers,id'],
            'room_no' => ['nullable', 'string', 'max:40'],
        ]);

        if ($v['end_time'] <= $v['start_time']) {
            return back()->withInput()->withErrors(['end_time' => 'End time must be after start time.']);
        }

        // Prevent teacher double-booking across sections on the same day & overlapping time
        if (! empty($v['teacher_id'])) {
            $clash = ClassRoutine::with('section.schoolClass')
                ->where('academic_year_id', $year->id)
                ->where('day_of_week', $v['day_of_week'])
                ->where('teacher_id', (int) $v['teacher_id'])
                ->where('start_time', '<', $v['end_time'])
                ->where('end_time', '>', $v['start_time'])
                ->first();

            if ($clash) {
                $secLabel = $clash->section?->label() ?? 'another section';

                return back()->withInput()->withErrors([
                    'teacher_id' => "Teacher is already scheduled in {$secLabel} (" . SchoolTime::fmt($clash->start_time) . '–' . SchoolTime::fmt($clash->end_time) . ') on ' . HolidayCalendar::WEEKDAYS[$v['day_of_week']] . '.',
                ]);
            }
        }

        ClassRoutine::create([
            'academic_year_id' => $year->id,
            'section_id' => (int) $v['section_id'],
            'day_of_week' => $v['day_of_week'],
            'period_no' => (int) $v['period_no'],
            'slot_type' => $v['slot_type'],
            'start_time' => $v['start_time'],
            'end_time' => $v['end_time'],
            'subject_id' => $v['slot_type'] === 'class' ? ($v['subject_id'] ?? null) : null,
            'custom_label' => $v['custom_label'] ?? null,
            'teacher_id' => $v['teacher_id'] ?? null,
            'room_no' => $v['room_no'] ?? null,
            'created_by' => $r->user()->id,
        ]);

        return redirect()->route('routines.index', [
            'tab' => 'class',
            'section_id' => $v['section_id'],
        ])->with('status', 'Class routine period added.');
    }

    public function copyClassDay(Request $r)
    {
        abort_unless($this->canManage($r), 403);
        $year = AcademicYear::current() ?? AcademicYear::orderByDesc('starts_on')->firstOrFail();

        $v = $r->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'from_day' => ['required', Rule::in(array_keys(HolidayCalendar::WEEKDAYS))],
            'to_day' => ['required', Rule::in(array_keys(HolidayCalendar::WEEKDAYS)), 'different:from_day'],
        ]);

        $sourceSlots = ClassRoutine::query()
            ->where('academic_year_id', $year->id)
            ->where('section_id', (int) $v['section_id'])
            ->where('day_of_week', $v['from_day'])
            ->orderBy('period_no')
            ->get();

        if ($sourceSlots->isEmpty()) {
            return back()->withErrors(['from_day' => 'No periods found on the source day to copy.']);
        }

        $copied = 0;
        foreach ($sourceSlots as $slot) {
            $exists = ClassRoutine::query()
                ->where('academic_year_id', $year->id)
                ->where('section_id', (int) $v['section_id'])
                ->where('day_of_week', $v['to_day'])
                ->where('start_time', $slot->start_time)
                ->exists();
            if ($exists) {
                continue;
            }
            ClassRoutine::create([
                'academic_year_id' => $year->id,
                'section_id' => (int) $v['section_id'],
                'day_of_week' => $v['to_day'],
                'period_no' => $slot->period_no,
                'slot_type' => $slot->slot_type,
                'start_time' => $slot->start_time,
                'end_time' => $slot->end_time,
                'subject_id' => $slot->subject_id,
                'custom_label' => $slot->custom_label,
                'teacher_id' => $slot->teacher_id,
                'room_no' => $slot->room_no,
                'created_by' => $r->user()->id,
            ]);
            $copied++;
        }

        return redirect()->route('routines.index', [
            'tab' => 'class',
            'section_id' => $v['section_id'],
        ])->with('status', "Copied {$copied} period(s) to " . HolidayCalendar::WEEKDAYS[$v['to_day']] . '.');
    }

    public function destroyClassSlot(Request $r, ClassRoutine $slot)
    {
        abort_unless($this->canManage($r), 403);
        $secId = $slot->section_id;
        $slot->delete();

        return redirect()->route('routines.index', ['tab' => 'class', 'section_id' => $secId])
            ->with('status', 'Period removed.');
    }

    public function storeExamSlot(Request $r, HolidayCalendar $cal)
    {
        abort_unless($this->canManage($r), 403);

        $v = $r->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'school_class_id' => ['required', 'exists:school_classes,id'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'custom_subject' => ['nullable', 'string', 'max:120'],
            'exam_date' => ['required', 'date'],
            'start_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'end_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'room_no' => ['nullable', 'string', 'max:60'],
            'instructions' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($v['subject_id']) && trim((string) ($v['custom_subject'] ?? '')) === '') {
            return back()->withInput()->withErrors(['subject_id' => 'Select a subject or enter a paper title.']);
        }
        if ($v['end_time'] <= $v['start_time']) {
            return back()->withInput()->withErrors(['end_time' => 'End time must be after start time.']);
        }

        ExamRoutine::create([
            'exam_id' => (int) $v['exam_id'],
            'school_class_id' => (int) $v['school_class_id'],
            'subject_id' => $v['subject_id'] ?? null,
            'custom_subject' => $v['custom_subject'] ?? null,
            'exam_date' => $v['exam_date'],
            'start_time' => $v['start_time'],
            'end_time' => $v['end_time'],
            'room_no' => $v['room_no'] ?? null,
            'instructions' => $v['instructions'] ?? null,
            'created_by' => $r->user()->id,
        ]);

        $hol = $cal->forDate($v['exam_date']);
        $warn = $hol ? " (Note: {$v['exam_date']} is marked as {$hol['title']})" : '';

        return redirect()->route('routines.index', [
            'tab' => 'exam',
            'exam_id' => $v['exam_id'],
            'school_class_id' => $v['school_class_id'],
        ])->with('status', 'Exam schedule entry saved.' . $warn);
    }

    public function destroyExamSlot(Request $r, ExamRoutine $slot)
    {
        abort_unless($this->canManage($r), 403);
        $examId = $slot->exam_id;
        $classId = $slot->school_class_id;
        $slot->delete();

        return redirect()->route('routines.index', [
            'tab' => 'exam',
            'exam_id' => $examId,
            'school_class_id' => $classId,
        ])->with('status', 'Exam schedule entry removed.');
    }

    public function storeHolidayRange(Request $r, HolidayCalendar $cal)
    {
        abort_unless($this->canManage($r), 403);

        $v = $r->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(HolidayCalendar::HOLIDAY_TYPES))],
        ]);

        $count = $cal->addDateRange(
            $v['start_date'],
            $v['end_date'] ?? null,
            $v['title'],
            $v['type'],
            $r->user()->id
        );

        $calYear = (int) substr($v['start_date'], 0, 4);

        return redirect()->route('routines.index', ['tab' => 'holidays', 'cal_year' => $calYear])
            ->with('status', "Saved {$count} holiday day(s) for \"{$v['title']}\".");
    }

    public function loadGovernmentHolidays(Request $r, HolidayCalendar $cal)
    {
        abort_unless($this->canManage($r), 403);

        $v = $r->validate([
            'cal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $added = $cal->seedGovernmentHolidays((int) $v['cal_year'], $r->user()->id);

        return redirect()->route('routines.index', ['tab' => 'holidays', 'cal_year' => $v['cal_year']])
            ->with('status', $added > 0
                ? "Added {$added} mandatory Government calendar holiday(s) for {$v['cal_year']}."
                : "All mandatory Government holidays for {$v['cal_year']} were already present.");
    }

    public function destroyHoliday(Request $r, SchoolHoliday $holiday)
    {
        abort_unless($this->canManage($r), 403);
        $calYear = (int) $holiday->holiday_date->format('Y');
        $holiday->delete();

        return redirect()->route('routines.index', ['tab' => 'holidays', 'cal_year' => $calYear])
            ->with('status', 'Holiday removed.');
    }

    public function printClass(Request $r)
    {
        $year = AcademicYear::current() ?? AcademicYear::orderByDesc('starts_on')->first();
        $viewMode = $r->query('view_mode') === 'teacher' ? 'teacher' : 'section';
        $section = $viewMode === 'section' ? Section::with('schoolClass')->find((int) $r->query('section_id')) : null;
        $teacher = $viewMode === 'teacher' ? Teacher::with('user')->find((int) $r->query('teacher_id')) : null;

        $slots = collect();
        if ($year && ($section || $teacher)) {
            $q = ClassRoutine::with(['subject', 'teacher.user', 'section.schoolClass'])
                ->where('academic_year_id', $year->id)
                ->orderBy('period_no')
                ->orderBy('start_time');
            if ($teacher) {
                $q->where('teacher_id', $teacher->id);
            } else {
                $q->where('section_id', $section->id);
            }
            $slots = $q->get()->groupBy('day_of_week');
        }

        return view('routines.print_class', [
            'school' => Setting::get('school.name', 'School Name'),
            'year' => $year,
            'viewMode' => $viewMode,
            'section' => $section,
            'teacher' => $teacher,
            'weekdays' => HolidayCalendar::WEEKDAYS,
            'slots' => $slots,
        ]);
    }

    public function printExam(Request $r)
    {
        $exam = Exam::with('academicYear')->findOrFail((int) $r->query('exam_id'));
        $schoolClass = SchoolClass::findOrFail((int) $r->query('school_class_id'));
        $slots = ExamRoutine::with('subject')
            ->where('exam_id', $exam->id)
            ->where('school_class_id', $schoolClass->id)
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->get();

        return view('routines.print_exam', [
            'school' => Setting::get('school.name', 'School Name'),
            'exam' => $exam,
            'schoolClass' => $schoolClass,
            'slots' => $slots,
        ]);
    }

    public function printHolidays(Request $r, HolidayCalendar $cal)
    {
        $calYear = (int) $r->query('cal_year', date('Y'));
        $holidays = SchoolHoliday::query()->whereYear('holiday_date', $calYear)->orderBy('holiday_date')->get();

        return view('routines.print_holidays', [
            'school' => Setting::get('school.name', 'School Name'),
            'calYear' => $calYear,
            'holidays' => $holidays,
            'holidayTypes' => HolidayCalendar::HOLIDAY_TYPES,
            'weeklyDays' => array_map(fn ($d) => HolidayCalendar::WEEKDAYS[$d] ?? $d, $cal->weeklyDays()),
        ]);
    }
}
