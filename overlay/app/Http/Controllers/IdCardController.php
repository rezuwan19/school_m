<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;

class IdCardController extends Controller
{
    public function student(Student $student)
    {
        return $this->sheet(collect([$this->studentCard($student)]));
    }

    public function teacher(Teacher $teacher)
    {
        $teacher->load(['user', 'documents']);
        $photoDoc = $teacher->photoDocument();

        return $this->sheet(collect([[
            'uid' => $teacher->uid,
            'name' => $teacher->user->name ?? '',
            'line1' => $teacher->designation ?? 'Teacher',
            'line2' => 'Employee No: ' . $teacher->employee_no . ($teacher->blood_group ? ' | Blood: ' . $teacher->blood_group : ''),
            'photo' => $photoDoc ? route('teachers.documents.show', [$teacher->uid, $photoDoc->id]) : null,
        ]]));
    }

    /** একটি সেকশনের সব শিক্ষার্থীর কার্ড একসাথে প্রিন্ট */
    public function section(Request $r)
    {
        $year = AcademicYear::current();
        $cards = Enrollment::with('student', 'section.schoolClass')->where('academic_year_id', $year?->id)->where('section_id', (int) $r->query('section_id'))
            ->orderBy('roll_no')->get()->filter(fn ($e) => $e->student && $e->student->status === 'active')
            ->map(fn ($e) => $this->studentCard($e->student, $e))->values();

        return $this->sheet($cards);
    }

    private function studentCard(Student $s, ?Enrollment $e = null): array
    {
        $e ??= $s->currentEnrollment();
        $photoDoc = $s->photoDocument();

        return [
            'uid' => $s->uid,
            'name' => $s->name,
            'line1' => $e ? $e->section->label() . ' | Roll ' . $e->roll_no : '',
            'line2' => $e ? 'Session ' . $e->academicYear->name . ($s->blood_group ? ' | Blood: ' . $s->blood_group : '') : ($s->blood_group ? 'Blood: ' . $s->blood_group : ''),
            'photo' => $photoDoc ? route('students.documents.show', [$s->uid, $photoDoc->id]) : null,
        ];
    }

    private function sheet($cards)
    {
        return view('idcard.sheet', ['cards' => $cards, 'school' => Setting::get('school.name', 'School Name')]);
    }
}
