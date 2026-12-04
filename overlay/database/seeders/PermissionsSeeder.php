<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * admitcard v2.1-এর "Teacher permissions A to Z" তালিকা, Spatie permission হিসেবে।
 * ক্লাস/গ্রুপ/পরীক্ষা/বিষয়ের পরিধি (scope) আলাদা Policy দিয়ে হবে, কারণ নতুন সিস্টেমে
 * "ক্লাস-হেড" ও "সাবজেক্ট-টিচার" অ্যাসাইনমেন্ট থেকেই পরিধি আসে।
 */
class PermissionsSeeder extends Seeder
{
    public const ALL = [
        'students.view', 'students.create', 'students.update', 'students.delete', 'students.import',
        'admitcards.print',
        'results.marks',      // নম্বর ইনপুট, রেজাল্ট শিট ও মার্কশিট দেখা
        'results.setup',      // পরীক্ষা সেটআপ: বিষয়, পূর্ণমান, পাস %, গ্রেড, নিয়ম
        'results.publish',    // শিক্ষার্থীদের কাছে প্রকাশ
        'management.classes', 'management.subjects', 'management.exams', 'management.settings',
        'backup.download',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ALL as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        // পুরনো সিস্টেমের মতো: টিচার-পারমিশন ম্যানেজ, প্রোগ্রাম আপডেট, ব্যাকআপ রিস্টোর শুধু সুপার অ্যাডমিন
        Permission::firstOrCreate(['name' => 'staff.manage', 'guard_name' => 'web']);

        $super = Role::findByName('super_admin', 'web');
        $super->syncPermissions(Permission::all());

        // প্রিন্সিপাল: ব্যবস্থাপনা ও ফলাফলের সব, শুধু staff.manage ও ব্যাকআপ বাদে
        Role::findByName('principal', 'web')->syncPermissions(
            array_values(array_diff(self::ALL, ['backup.download']))
        );

        // টিচার: ডিফল্টে শুধু শিক্ষার্থী দেখা ও নম্বর ইনপুট (পরিধি Policy দিয়ে সীমিত হবে)
        Role::findByName('teacher', 'web')->syncPermissions(['students.view', 'results.marks']);
    }
}
