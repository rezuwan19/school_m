<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $cred = $request->validate([
            'email' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) $cred['email']);
        $user = $this->resolveLoginUser($identifier);

        if ($user && $user->is_active && Hash::check((string) $cred['password'], $user->password)) {
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();

            AuditLog::record(
                'auth.login',
                $user,
                null,
                ['login_id' => $identifier, 'email' => $user->email, 'remember' => $request->boolean('remember')],
                $user->id,
                $request->ip(),
                "Signed in ({$user->email})"
            );

            return redirect()->intended(route('dashboard'));
        }

        AuditLog::record(
            'auth.login_failed',
            null,
            null,
            ['login_id' => $identifier],
            null,
            $request->ip(),
            "Failed login attempt for {$identifier}"
        );

        return back()
            ->withErrors(['email' => 'Wrong email / mobile / Staff ID or password, or the account is disabled.'])
            ->onlyInput('email');
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user) {
            AuditLog::record(
                'auth.logout',
                $user,
                null,
                ['email' => $user->email],
                $user->id,
                $request->ip(),
                "Signed out ({$user->email})"
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function resolveLoginUser(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }

        // 1. Exact email match
        $byEmail = User::where('email', $identifier)->first();
        if ($byEmail) {
            return $byEmail;
        }

        // 2. Teacher permanent UID (e.g. T0000042) or Employee No. (e.g. 10004)
        $byStaffCode = Teacher::with('user')
            ->where('uid', strtoupper($identifier))
            ->orWhere('employee_no', $identifier)
            ->first();
        if ($byStaffCode?->user) {
            return $byStaffCode->user;
        }

        // 3. Mobile number match (01XXXXXXXXX / +8801XXXXXXXXX)
        $digits = (string) preg_replace('/\D+/', '', $identifier);
        if (strlen($digits) === 13 && str_starts_with($digits, '8801')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0' . $digits;
        }

        if (strlen($digits) >= 7) {
            $activeUsers = User::where('phone', $digits)->where('is_active', true)->get();
            if ($activeUsers->count() === 1) {
                return $activeUsers->first();
            }

            $teacherUsers = Teacher::with('user')
                ->where('phone', $digits)
                ->where('status', 'active')
                ->get()
                ->pluck('user')
                ->filter(fn ($u) => $u && $u->is_active)
                ->unique('id')
                ->values();

            if ($teacherUsers->count() === 1) {
                return $teacherUsers->first();
            }
        }

        return null;
    }
}
