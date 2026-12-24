<?php

namespace App\Services\Staff;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class StaffRoleService
{
    /** Roles that are NEVER part of the Staff directory (separate portals/creators). */
    public const EXCLUDED_FROM_STAFF = ['super_admin', 'principal', 'attendance_scanner', 'student', 'guardian'];

    /** Teaching roles inside Staff. */
    public const TEACHING_ROLES = [
        'teacher' => 'Assistant Teacher',
        'head_teacher' => 'Headmaster',
    ];

    /** Built-in general/support Staff roles. */
    public const BUILTIN_GENERAL_STAFF_ROLES = [
        'peon' => [
            'label' => 'Peon / Office Support',
            'subtitle' => 'General office support & fourth-class staff',
        ],
        'accountant' => [
            'label' => 'Accountant',
            'subtitle' => 'Fee structures, invoicing, cash collection & reports',
        ],
        'computer_operator' => [
            'label' => 'Computer Operator',
            'subtitle' => 'Office computer operator — attendance PDF print disabled by default unless delegated',
        ],
    ];

    public function ensureDefaultStaffRoles(): void
    {
        foreach (self::TEACHING_ROLES as $name => $label) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (self::BUILTIN_GENERAL_STAFF_ROLES as $name => $meta) {
            $r = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if (! $r->display_label) {
                $r->update(['display_label' => $meta['label'], 'subtitle' => $meta['subtitle']]);
            }
        }
    }

    public function isTeachingRole(string $roleName): bool
    {
        return array_key_exists($roleName, self::TEACHING_ROLES);
    }

    public function roleLabel(?string $roleName): string
    {
        if (! $roleName) {
            return 'Assistant Teacher';
        }
        if (isset(self::TEACHING_ROLES[$roleName])) {
            return self::TEACHING_ROLES[$roleName];
        }
        if (isset(self::BUILTIN_GENERAL_STAFF_ROLES[$roleName])) {
            return self::BUILTIN_GENERAL_STAFF_ROLES[$roleName]['label'];
        }
        if ($roleName === 'principal') {
            return 'Principal (2nd Admin)';
        }
        if ($roleName === 'super_admin') {
            return 'Super Admin';
        }

        $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

        return $role?->display_label ?: ucwords(str_replace(['_', '-'], ' ', $roleName));
    }

    /**
     * Return grouped role options selectable when creating/editing Staff.
     *
     * @return array{teaching: array<string, string>, general: array<string, string>}
     */
    public function staffRoleOptions(bool $canAppointHead): array
    {
        $this->ensureDefaultStaffRoles();

        $teaching = ['teacher' => self::TEACHING_ROLES['teacher']];
        if ($canAppointHead) {
            $teaching['head_teacher'] = self::TEACHING_ROLES['head_teacher'];
        }

        $general = [];
        foreach (self::BUILTIN_GENERAL_STAFF_ROLES as $name => $meta) {
            $general[$name] = $meta['label'];
        }

        $customRoles = Role::query()
            ->where('guard_name', 'web')
            ->whereNotIn('name', array_merge(
                self::EXCLUDED_FROM_STAFF,
                array_keys(self::TEACHING_ROLES),
                array_keys(self::BUILTIN_GENERAL_STAFF_ROLES)
            ))
            ->orderBy('name')
            ->get();

        foreach ($customRoles as $r) {
            $general[$r->name] = $r->display_label ?: ucwords(str_replace(['_', '-'], ' ', $r->name));
        }

        return [
            'teaching' => $teaching,
            'general' => $general,
        ];
    }

    /**
     * All valid staff role keys (excluding super_admin, principal, student, guardian).
     *
     * @return list<string>
     */
    public function allowedStaffRoleKeys(): array
    {
        $opts = $this->staffRoleOptions(true);

        return array_values(array_unique(array_merge(array_keys($opts['teaching']), array_keys($opts['general']))));
    }

    /**
     * Create a new custom Staff role with optional permissions.
     *
     * @param  list<string>  $permissions
     */
    public function createCustomRole(string $displayLabel, ?string $subtitle = null, array $permissions = []): Role
    {
        $cleanLabel = trim($displayLabel);
        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $cleanLabel), '_'));
        if ($slug === '' || in_array($slug, self::EXCLUDED_FROM_STAFF, true)) {
            $slug = 'staff_' . substr(md5($cleanLabel . microtime(true)), 0, 6);
        }

        $role = Role::firstOrCreate(
            ['name' => $slug, 'guard_name' => 'web'],
            ['display_label' => $cleanLabel, 'subtitle' => $subtitle ?: 'Custom school staff role']
        );

        if (! $role->display_label) {
            $role->update(['display_label' => $cleanLabel, 'subtitle' => $subtitle ?: $role->subtitle]);
        }

        if ($permissions !== []) {
            foreach ($permissions as $p) {
                Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            }
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }
}
