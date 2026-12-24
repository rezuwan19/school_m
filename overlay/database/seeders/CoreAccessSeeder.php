<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** v0.1-এর নতুন পারমিশন ও রোল অনুযায়ী বরাদ্দ (PermissionsSeeder-এর পরে চলে) */
class CoreAccessSeeder extends Seeder
{
    public const NEW = ['scan.use', 'fees.collect', 'fees.invoice', 'fees.waive', 'attendance.scan', 'attendance.view', 'attendance.print', 'teachers.manage'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::NEW as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        Role::findByName('super_admin', 'web')->syncPermissions(Permission::all());
        Role::findByName('principal', 'web')->givePermissionTo(['scan.use', 'fees.invoice', 'fees.waive', 'attendance.view', 'attendance.print', 'teachers.manage', 'students.create', 'students.update', 'students.view']);
        Role::findByName('head_teacher', 'web')->syncPermissions(['students.view', 'students.create', 'students.update', 'attendance.view', 'attendance.print', 'scan.use', 'teachers.manage', 'results.marks']);
        Role::findByName('accountant', 'web')->givePermissionTo(['students.view', 'scan.use', 'fees.collect', 'fees.invoice']);
        Role::findByName('teacher', 'web')->givePermissionTo(['students.view', 'scan.use', 'attendance.view']);
        Role::findByName('attendance_scanner', 'web')->syncPermissions(['attendance.scan']);
        Role::firstOrCreate(['name' => 'computer_operator', 'guard_name' => 'web']);
    }
}
