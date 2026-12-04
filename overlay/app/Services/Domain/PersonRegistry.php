<?php

namespace App\Services\Domain;

use App\Models\PersonEvent;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PersonRegistry
{
    /**
     * নতুন শিক্ষার্থী: স্থায়ী ইউনিক আইডি + ভর্তির ইতিহাস + প্রথম এনরোলমেন্ট।
     *
     * @param  array<string, mixed>  $data  name, father_name, ... admitted_on
     * @param  array{academic_year_id: int, section_id: int, roll_no: int, study_group_id?: ?int, student_type?: string}  $enr
     */
    public function admitStudent(array $data, array $enr, ?int $by = null): Student
    {
        return DB::transaction(function () use ($data, $enr, $by) {
            $status = $data['status'] ?? 'active';
            $s = Student::create(array_merge($data, [
                'admitted_on' => $data['admitted_on'] ?? today()->toDateString(),
                'status' => $status,
            ]));
            PersonEvent::record('student', $s->id, 'admitted', $s->admitted_on?->toDateString(), ['uid' => $s->uid, 'status' => $status], $by);
            (new EnrollmentService())->enroll(
                $s, (int) $enr['academic_year_id'], (int) $enr['section_id'], (int) $enr['roll_no'],
                $enr['study_group_id'] ?? null, $enr['student_type'] ?? 'regular', $by, $enr['shift'] ?? null
            );

            return $s->fresh();
        });
    }

    /**
     * নতুন টিচার: লগইন অ্যাকাউন্ট + স্থায়ী আইডি। (রোল বসানো কল-কারীর কাজ)
     *
     * @param  array{name: string, email: string, password: string, phone?: ?string}  $userData
     * @param  array<string, mixed>  $data  employee_no, designation, phone, joined_on
     * @return array{0: User, 1: Teacher}
     */
    public function hireTeacher(array $userData, array $data, ?int $by = null): array
    {
        return DB::transaction(function () use ($userData, $data, $by) {
            $user = User::create([
                'name' => $userData['name'], 'email' => $userData['email'], 'phone' => $userData['phone'] ?? null,
                'password' => $userData['password'], 'is_active' => true,
            ]);
            $t = Teacher::create(array_merge($data, ['user_id' => $user->id, 'status' => 'active', 'is_active' => true]));
            PersonEvent::record('teacher', $t->id, 'joined', $t->joined_on?->toDateString(), ['uid' => $t->uid], $by);

            return [$user, $t];
        });
    }

    /** ছেড়ে যাওয়া: আইডি ও ইতিহাস থেকে যায়, শুধু অবস্থা বদলায় (মোছা হয় না) */
    public function markLeft(Student|Teacher $p, ?string $date = null, ?string $reason = null, ?int $by = null): void
    {
        DB::transaction(function () use ($p, $date, $reason, $by) {
            $date ??= today()->toDateString();
            $p->update($p instanceof Teacher ? ['status' => 'left', 'left_on' => $date, 'is_active' => false] : ['status' => 'left', 'left_on' => $date]);
            if ($p instanceof Teacher && $p->user) {
                $p->user->update(['is_active' => false]);
            }
            PersonEvent::record($p instanceof Teacher ? 'teacher' : 'student', $p->id, 'left', $date, ['reason' => $reason], $by);
        });
    }

    public function readmit(Student|Teacher $p, ?int $by = null): void
    {
        DB::transaction(function () use ($p, $by) {
            $p->update($p instanceof Teacher ? ['status' => 'active', 'left_on' => null, 'is_active' => true] : ['status' => 'active', 'left_on' => null]);
            if ($p instanceof Teacher && $p->user) {
                $p->user->update(['is_active' => true]);
            }
            PersonEvent::record($p instanceof Teacher ? 'teacher' : 'student', $p->id, 'readmitted', null, [], $by);
        });
    }
}
