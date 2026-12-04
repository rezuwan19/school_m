<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Super Admin (1st Admin) access control panel:
 * lets the software provider allow or revoke permissions for Principal (2nd Admin),
 * Head Teacher (Headmaster), Accountant, and Teacher.
 */
class AccessController extends Controller
{
    /** @var array<string, array{label: string, subtitle: string}> */
    public const MANAGEABLE_ROLES = [
        'principal' => [
            'label' => 'Principal (2nd Admin)',
            'subtitle' => 'School owner — oversees collections, attendance, teachers & students',
        ],
        'head_teacher' => [
            'label' => 'Head Teacher (Headmaster)',
            'subtitle' => 'Senior academic lead under Principal — manages teachers, students & attendance',
        ],
        'accountant' => [
            'label' => 'Accountant',
            'subtitle' => 'Fee structures, invoicing, cash collection & reports',
        ],
        'teacher' => [
            'label' => 'Teacher',
            'subtitle' => 'Class teachers & subject teachers',
        ],
        'attendance_scanner' => [
            'label' => 'Attendance Scanner (Gate Kiosk)',
            'subtitle' => 'Dedicated gate barcode scanner account — attendance scan only',
        ],
    ];

    /** @var array<string, array<string, string>> */
    public const PERMISSION_GROUPS = [
        'Teachers & Hierarchy' => [
            'teachers.manage' => 'Create & organize teachers (Head / Class / Subject)',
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

    public function index()
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = [];
        foreach (self::MANAGEABLE_ROLES as $roleName => $meta) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $roles[$roleName] = [
                'meta' => $meta,
                'permissions' => $role->permissions()->pluck('name')->all(),
            ];
        }

        return view('access.index', [
            'roles' => $roles,
            'groups' => self::PERMISSION_GROUPS,
        ]);
    }

    public function update(Request $request)
    {
        $allowed = collect(self::PERMISSION_GROUPS)->flatMap(fn ($items) => array_keys($items))->all();

        $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'nullable|array',
            'permissions.*.*' => 'string|in:' . implode(',', $allowed),
        ]);

        $submitted = $request->input('permissions', []);

        foreach (array_keys(self::MANAGEABLE_ROLES) as $roleName) {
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
}
