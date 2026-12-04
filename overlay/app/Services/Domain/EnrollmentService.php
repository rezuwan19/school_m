<?php

namespace App\Services\Domain;

use App\Models\Enrollment;
use App\Models\PersonEvent;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Services\Results\OptionalSubjectChoice;
use DomainException;
use Illuminate\Support\Facades\DB;

class EnrollmentService
{
    /** নতুন শিক্ষাবর্ষে ভর্তি/প্রমোশন। ইউনিক আইডি একই থাকে; আগের এনরোলমেন্ট ইতিহাস হিসেবে থেকে যায়। */
    public function enroll(Student $student, int $yearId, int $sectionId, int $roll, ?int $groupId = null, string $type = 'regular', ?int $by = null, ?string $shift = null): Enrollment
    {
        return DB::transaction(function () use ($student, $yearId, $sectionId, $roll, $groupId, $type, $by, $shift) {
            if (Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $yearId)->exists()) {
                throw new DomainException('This student is already enrolled in that academic year.');
            }
            if (Enrollment::query()->where('academic_year_id', $yearId)->where('section_id', $sectionId)->where('roll_no', $roll)->exists()) {
                throw new DomainException("Roll {$roll} is already used in that section.");
            }

            $prev = $student->currentEnrollment();
            $e = Enrollment::create([
                'student_id' => $student->id, 'academic_year_id' => $yearId, 'section_id' => $sectionId,
                'study_group_id' => $groupId, 'shift' => $shift, 'roll_no' => $roll, 'student_type' => $type, 'status' => 'active',
            ]);
            $e->load(['section.schoolClass', 'academicYear']);

            $event = 'enrolled';
            if ($prev) {
                $a = $prev->section->schoolClass->numeric_level;
                $b = $e->section->schoolClass->numeric_level;
                $event = $b > $a ? 'promoted' : ($b === $a ? 'repeated' : 'demoted');
            }
            PersonEvent::record('student', $student->id, $event, null, [
                'year' => $e->academicYear->name, 'to' => $e->label(),
                'from' => $prev ? $prev->label() . ' (' . $prev->academicYear->name . ')' : null,
            ], $by);

            return $e;
        });
    }

    /** একই বছরে সেকশন/রোল বদল */
    public function reassign(Enrollment $e, int $sectionId, int $roll, ?int $by = null): Enrollment
    {
        return DB::transaction(function () use ($e, $sectionId, $roll, $by) {
            $taken = Enrollment::query()->where('academic_year_id', $e->academic_year_id)->where('section_id', $sectionId)
                ->where('roll_no', $roll)->where('id', '!=', $e->id)->exists();
            if ($taken) {
                throw new DomainException("Roll {$roll} is already used in that section.");
            }
            $e->load(['section.schoolClass']);
            $from = $e->label();
            $e->update(['section_id' => $sectionId, 'roll_no' => $roll]);
            $e->load(['section.schoolClass']);
            PersonEvent::record('student', $e->student_id, 'section_or_roll_changed', null, ['from' => $from, 'to' => $e->label()], $by);

            return $e;
        });
    }

    /**
     * ঐচ্ছিক বিষয় বাছাই (Main/Optional), গ্রুপের নিয়ম অনুযায়ী যাচাই করে।
     *
     * @param  list<int>  $mainIds
     * @param  list<int>  $optIds
     */
    public function setSubjects(Enrollment $e, array $mainIds, array $optIds, ?int $by = null): void
    {
        $group = $e->study_group_id ? StudyGroup::find($e->study_group_id) : null;
        if (! $group) {
            throw new DomainException('Choose a study group first.');
        }
        $subs = Subject::query()->where(fn ($q) => $q->whereNull('study_group_id')->orWhere('study_group_id', $group->id))->get();
        $pool = $subs->where('kind', 'choice')->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
        $only4 = $subs->where('kind', 'additional')->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

        $r = OptionalSubjectChoice::validate($mainIds, $optIds, $pool, $only4, (int) $group->main_optional_count, (int) $group->max_fourth_count);
        if ($r['error'] !== '') {
            throw new DomainException($r['error']);
        }

        DB::transaction(function () use ($e, $r, $by) {
            DB::table('enrollment_subjects')->where('enrollment_id', $e->id)->delete();
            $now = now();
            $rows = [];
            foreach ($r['main'] as $id) {
                $rows[] = ['enrollment_id' => $e->id, 'subject_id' => $id, 'role' => 'main', 'created_at' => $now, 'updated_at' => $now];
            }
            foreach ($r['opts'] as $id) {
                $rows[] = ['enrollment_id' => $e->id, 'subject_id' => $id, 'role' => 'optional', 'created_at' => $now, 'updated_at' => $now];
            }
            if ($rows) {
                DB::table('enrollment_subjects')->insert($rows);
            }
            PersonEvent::record('student', $e->student_id, 'subjects_changed', null, ['main' => $r['main'], 'optional' => $r['opts']], $by);
        });
    }
}
