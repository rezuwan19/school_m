<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // ক্লাস-হেড আলাদা রোল নয়: sections.class_teacher_id দিয়ে নির্ধারিত হয়; তবে head_teacher (হেডমাস্টার) আলাদা রোল।
        foreach (['super_admin', 'principal', 'head_teacher', 'accountant', 'teacher', 'attendance_scanner', 'student', 'guardian'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }
}
