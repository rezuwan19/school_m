<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Staff\StaffRoleService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Super Admin (1st Admin) access control panel:
 * governs permissions for Principal (2nd Admin), Headmaster, Assistant Teacher,
 * and custom Staff roles, plus separate Principal account creation.
 */
class AccessController extends Controller
{
    /** @var array<string, array{label: string, subtitle: string}> */
    public const MANAGEABLE_ROLES = [
        'principal' => [
            'label' => 'Principal (2nd Admin)',
            'subtitle' => 'School owner — separate from Staff list; oversees collections, attendance, staff & students',
        ],
        'head_teacher' => [
            'label' => 'Headmaster (Head Teacher)',
            'subtitle' => 'Senior academic lead in Staff — manages assistant teachers, students & attendance',
        ],
        'teacher' => [
            'label' => 'Assistant Teacher',
            'subtitle' => 'Class teachers & subject specialist teachers in Staff',
        ],
        'accountant' => [
            'label' => 'Accountant',
            'subtitle' => 'Fee structures, invoicing, cash collection & reports',
        ],
        'attendance_scanner' => [
            'label' => 'Attendance Scanner (Gate Kiosk)',
            'subtitle' => 'Dedicated gate barcode scanner account — attendance scan only',
        ],
        'peon' => [
            'label' => 'Peon / Office Support',
            'subtitle' => 'General office & fourth-class support staff',
        ],
        'computer_operator' => [
            'label' => 'Computer Operator',
            'subtitle' => 'Office computer operator — attendance PDF print disabled by default unless delegated',
        ],
    ];

    /** @var array<string, array<string, string>> */
    public const PERMISSION_GROUPS = [
        'Staff & Hierarchy' => [
            'teachers.manage' => 'Create & organize staff, headmaster, class & subject teachers',
        ],
        'Students & Admissions' => [
            'students.view' => 'View student directory & profiles',
            'students.create' => 'Admit new students',
            'students.update' => 'Promote / enrol & update student status',
            'students.delete' => 'Remove student records',
            'students.import' => 'Bulk import students',
            'admitcards.print' => 'Print admit cards',
        ],
        'Attendance & ID Scan' => [
            'scan.use' => 'Use ID card / barcode scanner',
            'attendance.scan' => 'Operate attendance kiosk scanner',
            'attendance.view' => 'View daily & class-wise attendance reports',
            'attendance.print' => 'Print & download daily/monthly Teacher & Student attendance PDFs',
        ],
        'Fees & Billing' => [
            'fees.invoice' => 'Manage fee structure, dues & collection reports',
            'fees.collect' => 'Collect cash payments & issue receipts',
            'fees.waive' => 'Approve fee waivers / discounts',
        ],
        'Results & Exams' => [
            'results.marks' => 'Enter & view student marks',
            'results.setup' => 'Configure exams, subjects & grading rules',
            'results.publish' => 'Publish results to students',
        ],
        'School Management & Notices' => [
            'management.classes' => 'Manage classes & sections',
            'management.subjects' => 'Manage subjects',
            'management.exams' => 'Manage exams',
            'management.settings' => 'Edit school settings & publish notices',
        ],
    ];

    /**
     * @return array<string, array{label: string, subtitle: string}>
     */
    private function allManageableRoles(StaffRoleService $roleSvc): array
    {
        $roleSvc->ensureDefaultStaffRoles();
        $map = self::MANAGEABLE_ROLES;

        $customs = Role::query()
            ->where('guard_name', 'web')
            ->whereNotIn('name', array_merge(['super_admin', 'student', 'guardian'], array_keys($map)))
            ->orderBy('name')
            ->get();

        foreach ($customs as $c) {
            $map[$c->name] = [
                'label' => $c->display_label ?: ucwords(str_replace(['_', '-'], ' ', $c->name)),
                'subtitle' => $c->subtitle ?: 'Custom staff role',
            ];
        }

        return $map;
    }

    public function index(StaffRoleService $roleSvc)
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $manageable = $this->allManageableRoles($roleSvc);
        $roles = [];
        foreach ($manageable as $roleName => $meta) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $roles[$roleName] = [
                'meta' => $meta,
                'permissions' => $role->permissions()->pluck('name')->all(),
            ];
        }

        $principals = User::role('principal')->orderBy('name')->get();
        $superAdmins = User::role('super_admin')->orderBy('name')->get();
        $scannerAccounts = User::role('attendance_scanner')->orderBy('name')->get();
        $selectableScannerUsers = User::with(['roles', 'teacher'])
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'attendance_scanner', 'student', 'guardian']))
            ->orderBy('name')
            ->get();

        return view('access.index', [
            'roles' => $roles,
            'groups' => self::PERMISSION_GROUPS,
            'principals' => $principals,
            'superAdmins' => $superAdmins,
            'scannerAccounts' => $scannerAccounts,
            'selectableScannerUsers' => $selectableScannerUsers,
        ]);
    }

    public function update(Request $request, StaffRoleService $roleSvc)
    {
        $allowed = collect(self::PERMISSION_GROUPS)->flatMap(fn ($items) => array_keys($items))->all();

        $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'nullable|array',
            'permissions.*.*' => 'string|in:' . implode(',', $allowed),
        ]);

        $submitted = $request->input('permissions', []);
        $manageable = $this->allManageableRoles($roleSvc);

        $oldPerms = [];
        $newPerms = [];

        foreach (array_keys($manageable) as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $existing = $role->permissions()->pluck('name')->sort()->values()->all();
            $wanted = collect(array_intersect($allowed, $submitted[$roleName] ?? []))->sort()->values()->all();
            foreach ($wanted as $permName) {
                Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            }
            if ($existing !== $wanted) {
                $oldPerms[$roleName] = $existing;
                $newPerms[$roleName] = $wanted;
            }
            $role->syncPermissions($wanted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::record(
            'access.permissions_updated',
            null,
            $oldPerms !== [] ? $oldPerms : null,
            $newPerms !== [] ? $newPerms : ['note' => 'Permissions saved without changes'],
            $request->user()?->id,
            $request->ip(),
            $newPerms !== [] ? ('Updated role permissions for: ' . implode(', ', array_keys($newPerms))) : 'Saved role permissions'
        );

        return back()->with('status', 'Role permissions updated successfully.');
    }

    public function storeRole(Request $request, StaffRoleService $roleSvc)
    {
        $allowed = collect(self::PERMISSION_GROUPS)->flatMap(fn ($items) => array_keys($items))->all();

        $v = $request->validate([
            'display_label' => ['required', 'string', 'max:80'],
            'subtitle' => ['nullable', 'string', 'max:180'],
            'role_permissions' => ['nullable', 'array'],
            'role_permissions.*' => ['string', Rule::in($allowed)],
        ]);

        $role = $roleSvc->createCustomRole(
            $v['display_label'],
            $v['subtitle'] ?? null,
            $v['role_permissions'] ?? []
        );

        AuditLog::record(
            'access.role_created',
            $role,
            null,
            [
                'role_key' => $role->name,
                'display_label' => $role->display_label,
                'permissions' => $v['role_permissions'] ?? [],
            ],
            $request->user()?->id,
            $request->ip(),
            "Created custom role '{$role->display_label}' ({$role->name})"
        );

        return back()->with('status', "Custom staff role '{$role->display_label}' ({$role->name}) created.");
    }

    public function storePrincipal(Request $request)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        Role::firstOrCreate(['name' => 'principal', 'guard_name' => 'web']);
        $user = User::create([
            'name' => $v['name'],
            'email' => $v['email'],
            'phone' => $v['phone'] ?? null,
            'password' => $v['password'],
            'is_active' => true,
        ]);
        $user->assignRole('principal');

        AuditLog::record(
            'access.principal_created',
            $user,
            null,
            ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => 'principal'],
            $request->user()?->id,
            $request->ip(),
            "Created Principal / Director account for {$user->name} ({$user->email})"
        );

        return back()->with('status', "Principal / Director account created for {$user->name} (kept separate from Staff list).");
    }

    public function storeSuperAdmin(Request $request)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::create([
            'name' => $v['name'],
            'email' => $v['email'],
            'phone' => $v['phone'] ?? null,
            'password' => $v['password'],
            'is_active' => true,
        ]);
        $user->assignRole('super_admin');

        AuditLog::record(
            'access.super_admin_created',
            $user,
            null,
            ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => 'super_admin'],
            $request->user()?->id,
            $request->ip(),
            "Created Super Admin account for {$user->name} ({$user->email})"
        );

        return back()->with('status', "Super Admin account created for {$user->name}.");
    }

    public function toggleLeadershipUser(Request $request, User $user)
    {
        abort_unless($user->hasAnyRole(['super_admin', 'principal', 'attendance_scanner']), 403);
        if ((int) $user->id === (int) $request->user()->id) {
            return back()->withErrors(['user' => 'You cannot disable your own account.']);
        }

        $wasActive = (bool) $user->is_active;
        $user->update(['is_active' => ! $wasActive]);

        AuditLog::record(
            'access.user_toggled',
            $user,
            ['is_active' => $wasActive],
            ['is_active' => (bool) $user->is_active, 'target_email' => $user->email],
            $request->user()?->id,
            $request->ip(),
            ($user->is_active ? 'Enabled' : 'Disabled') . " leadership user {$user->name} ({$user->email})"
        );

        return back()->with('status', "{$user->name} is now " . ($user->is_active ? 'Active' : 'Disabled') . '.');
    }

    public function resetLeadershipPassword(Request $request, User $user)
    {
        abort_unless($user->hasAnyRole(['super_admin', 'principal', 'attendance_scanner']), 403);

        $mode = (string) $request->input('mode', 'auto');
        if ($mode === 'auto') {
            $plain = 'Pass@' . random_int(1000, 9999);
        } else {
            $v = $request->validate(['new_password' => ['required', 'string', 'min:8', 'max:100']]);
            $plain = (string) $v['new_password'];
        }

        $user->update(['password' => $plain]);

        AuditLog::record(
            'access.password_reset',
            $user,
            null,
            ['target_email' => $user->email, 'mode' => $mode],
            $request->user()?->id,
            $request->ip(),
            "Reset password for leadership user {$user->name} ({$user->email})"
        );

        return back()->with('status', "New password for {$user->name} ({$user->email}): {$plain}");
    }

    public function storeScanner(Request $request)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        $digits = (string) preg_replace('/\D+/', '', (string) ($v['phone'] ?? ''));
        $plainPw = ! empty($v['password'])
            ? (string) $v['password']
            : (strlen($digits) >= 8 ? $digits : '12345678');

        $perm = Permission::firstOrCreate(['name' => 'attendance.scan', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'attendance_scanner', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $user = User::create([
            'name' => $v['name'],
            'email' => $v['email'],
            'phone' => $v['phone'] ?? null,
            'password' => $plainPw,
            'is_active' => true,
        ]);
        $user->assignRole('attendance_scanner');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::record(
            'access.scanner_created',
            $user,
            null,
            ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => 'attendance_scanner'],
            $request->user()?->id,
            $request->ip(),
            "Created dedicated Attendance Scanner account {$user->name} ({$user->email})"
        );

        return back()->with('status', "Dedicated Attendance Scanner account created for {$user->name} (Password: {$plainPw}).");
    }

    public function syncScannerUsers(Request $request)
    {
        $v = $request->validate([
            'scanner_user_ids' => ['nullable', 'array'],
            'scanner_user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $selectedIds = array_map('intval', $v['scanner_user_ids'] ?? []);
        Permission::firstOrCreate(['name' => 'attendance.scan', 'guard_name' => 'web']);

        $eligibleUsers = User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'attendance_scanner', 'student', 'guardian']))
            ->get();

        $granted = [];
        $revoked = [];
        foreach ($eligibleUsers as $u) {
            $shouldHave = in_array((int) $u->id, $selectedIds, true);
            $currentlyHas = $u->hasDirectPermission('attendance.scan');
            if ($shouldHave && ! $currentlyHas) {
                $u->givePermissionTo('attendance.scan');
                $granted[] = $u->email;
            } elseif (! $shouldHave && $currentlyHas) {
                $u->revokePermissionTo('attendance.scan');
                $revoked[] = $u->email;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::record(
            'access.scanner_users_synced',
            null,
            ['revoked' => $revoked],
            ['granted' => $granted, 'total_selected' => count($selectedIds)],
            $request->user()?->id,
            $request->ip(),
            'Updated Super Admin–selected Attendance Scanner users (' . count($selectedIds) . ' selected)'
        );

        return back()->with('status', 'Authorized Attendance Scanner user list updated (' . count($selectedIds) . ' individual user(s) selected).');
    }
}
