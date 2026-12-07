<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TeacherProfileUpdateRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function edit(Request $r)
    {
        return view('account.edit', [
            'user' => $r->user(),
        ]);
    }

    public function updateProfile(Request $r)
    {
        $u = $r->user();
        $v = $r->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($u->id)],
            'phone' => ['nullable', 'string', 'max:25'],
        ]);

        // Staff members (except Super Admin / Principal) require approval before profile changes go live
        if ($u->teacher && ! $u->hasAnyRole(['super_admin', 'principal'])) {
            $teacher = $u->teacher;
            $snapshot = TeacherProfileRequestController::buildSnapshot($teacher);
            $existingPending = TeacherProfileUpdateRequest::query()
                ->where('teacher_id', $teacher->id)
                ->where('status', 'pending')
                ->latest('id')
                ->first();

            $baseProposed = $existingPending?->proposed_data ?? $snapshot;
            $baseProposed['name'] = trim((string) $v['name']);
            $baseProposed['email'] = trim((string) $v['email']);
            $baseProposed['phone'] = ! empty($v['phone']) ? trim((string) $v['phone']) : null;

            if ($existingPending) {
                $existingPending->update([
                    'submitted_by' => $u->id,
                    'current_snapshot' => $snapshot,
                    'proposed_data' => $baseProposed,
                ]);
                $reqModel = $existingPending;
            } else {
                $reqModel = TeacherProfileUpdateRequest::create([
                    'teacher_id' => $teacher->id,
                    'submitted_by' => $u->id,
                    'status' => 'pending',
                    'current_snapshot' => $snapshot,
                    'proposed_data' => $baseProposed,
                ]);
            }

            AuditLog::record(
                'teacher_profile_request.submitted',
                $reqModel,
                null,
                ['teacher_uid' => $teacher->uid, 'changed_fields' => array_keys($reqModel->changedFields())],
                $u->id,
                $r->ip(),
                "Submitted profile update request #{$reqModel->id} via My Account"
            );

            return redirect()->route('my_profile.edit')
                ->with('status', 'Your profile update request has been sent to Headmaster / Principal / Super Admin. It will become visible once approved.');
        }

        $before = ['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone];
        $u->update([
            'name' => $v['name'],
            'email' => $v['email'],
            'phone' => $v['phone'] ?: null,
        ]);

        if ($u->teacher) {
            $u->teacher->update(['phone' => $v['phone'] ?: null]);
        }

        AuditLog::record('account.profile_updated', $u, $before, [
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
        ], $u->id);

        return back()->with('status', 'Account profile updated.');
    }

    public function updatePassword(Request $r)
    {
        $u = $r->user();
        $v = $r->validate([
            'current_password' => ['required', 'current_password'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $u->update(['password' => $v['new_password']]);
        AuditLog::record('account.password_changed', $u, null, null, $u->id);

        return back()->with('status', 'Password changed successfully.');
    }
}
