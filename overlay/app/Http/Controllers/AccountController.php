<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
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
