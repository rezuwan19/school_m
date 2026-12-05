<?php

namespace App\Http\Controllers;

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

        return view('access.index', [
            'roles' => $roles,
            'groups' => self::PERMISSION_GROUPS,
            'principals' => $principals,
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

        foreach (array_keys($manageable) as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $wanted = array_values(array_intersect($allowed, $submitted[$roleName] ?? []));
            foreach ($wanted as $permName) {
                Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            }
            $role->syncPermissions($wanted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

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

        return back()->with('status', "Principal account created for {$user->name} (kept separate from Staff list).");
    }
}
