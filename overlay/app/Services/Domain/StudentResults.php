<?php

namespace App\Services\Domain;

use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Services\Results\GradeScale;
use App\Services\Results\OptionalSubjectChoice;
use App\Services\Results\ResultCalculator;
use App\Services\Results\ResultRules;
use Illuminate\Support\Facades\DB;

/** ডাটাবেসের নম্বর থেকে ResultCalculator-এর ইনপুট বানিয়ে রেজাল্ট বের করে। */
class StudentResults
{
    /** শিক্ষার্থীর সব বছরের সব পরীক্ষার ফল (পুরনো থেকে নতুন) */
    public function forStudent(Student $s): array
    {
        $out = [];
        $enrollments = $s->enrollments()->with(['academicYear', 'section.schoolClass', 'studyGroup'])->get()
            ->sortBy(fn ($e) => $e->academicYear->starts_on);
        foreach ($enrollments as $e) {
            $examIds = DB::table('marks')->where('enrollment_id', $e->id)->distinct()->pluck('exam_id');
            foreach ($examIds as $examId) {
                $out[] = $this->forEnrollment($e, (int) $examId);
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function forEnrollment(Enrollment $e, int $examId): array
    {
        $exam = DB::table('exams')->find($examId);
        $gid = $e->study_group_id;
        $subs = Subject::query()
            ->where(fn ($q) => $gid ? $q->whereNull('study_group_id')->orWhere('study_group_id', $gid) : $q->whereNull('study_group_id'))
            ->orderBy('id')->get();

        $pool = $subs->where('kind', 'choice')->values();
        $poolIds = $pool->pluck('id')->map(fn ($i) => (int) $i)->all();
        $only4Ids = $subs->where('kind', 'additional')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $picked = DB::table('enrollment_subjects')->where('enrollment_id', $e->id)->get();
        $mainIds = $picked->where('role', 'main')->pluck('subject_id')->map(fn ($i) => (int) $i)->all();
        $optIds = $picked->where('role', 'optional')->pluck('subject_id')->map(fn ($i) => (int) $i)->all();

        $group = $gid ? StudyGroup::find($gid) : null;
        $n = $group ? min((int) $group->main_optional_count, count($poolIds)) : 0;
        [$chosen, $opts] = OptionalSubjectChoice::resolve($mainIds, $optIds, $poolIds, $only4Ids, $n);

        $row = fn ($x) => ['id' => (int) $x->id, 'code' => (string) $x->code, 'name' => $x->name, 'pair' => (string) ($x->pair_key ?? '')];
        $main = $subs->filter(fn ($x) => $x->kind === 'mandatory' || ($x->kind === 'choice' && in_array((int) $x->id, $chosen, true)))->map($row)->values()->all();
        $opt = $subs->filter(fn ($x) => in_array((int) $x->id, $opts, true))->map($row)->values()->all();
        $assess = $subs->where('kind', 'assess')->map($row)->values()->all();

        // এই পরীক্ষার পূর্ণমান: সেটআপ না থাকলে বোর্ডের পূর্ণমান (পুরনো সিস্টেমের মতোই)
        $exm = [];
        foreach ($subs as $x) {
            $exm[(int) $x->id] = ['inc' => 1, 'cq' => (float) $x->board_cq, 'mcq' => (float) $x->board_mcq, 'pr' => (float) $x->board_practical];
        }
        foreach (DB::table('exam_subjects')->where('exam_id', $examId)->get() as $es) {
            if (isset($exm[(int) $es->subject_id])) {
                $exm[(int) $es->subject_id] = ['inc' => (int) $es->is_included, 'cq' => (float) $es->cq, 'mcq' => (float) $es->mcq, 'pr' => (float) $es->practical];
            }
        }

        $marks = [];
        foreach (DB::table('marks')->where('enrollment_id', $e->id)->where('exam_id', $examId)->get() as $m) {
            $marks[(int) $m->subject_id] = [
                'cq' => $m->cq === null ? null : (float) $m->cq, 'mcq' => $m->mcq === null ? null : (float) $m->mcq,
                'pr' => $m->practical === null ? null : (float) $m->practical, 'absent' => (bool) $m->is_absent,
            ];
        }

        $rules = ResultRules::fromArray($this->ruleSettings($exam->pass_pct ?? null));
        $calc = new ResultCalculator();
        $r = $calc->studentResult($main, $opt, $assess, $exm, $marks, $rules, $this->scale($examId));

        return [
            'exam' => $exam->name, 'year' => $e->academicYear->name, 'class' => $e->section->schoolClass->name,
            'status' => $r['status'], 'gpa' => $r['gpa'], 'letter' => $r['letter'],
            'total_got' => $r['total_got'], 'total_max' => $r['total_max'],
            'units' => array_map(fn ($u) => ['name' => $u['name'], 'status' => $u['status'], 'grade' => $u['grade'], 'gp' => $u['gp'], 'got' => $u['got'], 'max' => $u['max']], $r['units']),
            'optional' => array_map(fn ($u) => ['name' => $u['name'], 'status' => $u['status'], 'grade' => $u['grade'], 'gp' => $u['gp']], $r['opt']),
            'assess' => array_map(fn ($u) => ['name' => $u['name'], 'status' => $u['status'], 'grade' => $u['grade']], $r['assess']),
        ];
    }

    /** @return array<string, mixed> */
    private function ruleSettings(mixed $examPassPct): array
    {
        $a = [];
        foreach (['pass_pct', 'part_pass', 'pair_each', 'fourth_base', 'gpa_cap', 'assess_in_gpa', 'fourth_fail_fails', 'gpa_round'] as $k) {
            $v = Setting::get('result.' . $k);
            if ($v !== null && $v !== '') {
                $a[$k] = $v;
            }
        }
        if ($examPassPct !== null) {
            $a['pass_pct'] = $examPassPct;
        }

        return $a;
    }

    private function scale(int $examId): GradeScale
    {
        $rows = DB::table('exam_grade_scales')->where('exam_id', $examId)->get();
        if ($rows->isEmpty()) {
            $rows = DB::table('grade_scales')->get();
        }
        if ($rows->isEmpty()) {
            return GradeScale::bangladeshDefault();
        }

        return new GradeScale($rows->map(fn ($r) => [(float) $r->min_percent, $r->grade, (float) $r->point])->all());
    }
}
