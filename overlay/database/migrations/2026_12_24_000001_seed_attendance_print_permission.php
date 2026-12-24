<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::firstOrCreate(['name' => 'attendance.print', 'guard_name' => 'web']);

        // Default access: Super Admin, Principal, and Headmaster (head_teacher)
        foreach (['super_admin', 'principal', 'head_teacher'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($perm)) {
                $role->givePermissionTo($perm);
            }
        }

        // Ensure Computer Operator role exists WITHOUT attendance.print by default
        $op = Role::firstOrCreate(['name' => 'computer_operator', 'guard_name' => 'web']);
        if (! $op->display_label) {
            $op->update([
                'display_label' => 'Computer Operator',
                'subtitle' => 'Office computer operator — attendance PDF print disabled by default unless delegated',
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('name', 'attendance.print')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
