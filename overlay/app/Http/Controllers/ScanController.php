<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Teacher;
use App\Services\Domain\ScanProfile;
use App\Services\Identity\UidGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScanController extends Controller
{
    public function index()
    {
        return view('scan.index');
    }

    /** USB বারকোড রিডার কীবোর্ডের মতো আইডি টাইপ করে Enter দেয়; এখানে সেটাই ধরা হয় */
    public function lookup(Request $r)
    {
        $p = UidGenerator::parse((string) $r->input('uid', ''));
        if (! $p) {
            return back()->withErrors(['uid' => 'Invalid ID. Scan again or type it again.']);
        }

        return redirect()->route('scan.show', $p['uid']);
    }

    public function show(Request $r, string $uid, ScanProfile $profile)
    {
        $p = UidGenerator::parse($uid);
        abort_unless($p, 404);
        $u = $r->user();

        if ($p['type'] === 'student') {
            $s = Student::query()->where('uid', $p['uid'])->first();
            if (! $s) {
                return redirect()->route('scan')->withErrors(['uid' => 'This ID is not in the system.']);
            }
            $result = $profile->forStudent($s, $u->getRoleNames()->all(), $u->teacher?->id);
            abort_if($result['sections'] === [], 403, 'You are not allowed to view this ID.');
            $this->audit($u->id, 'scan', 'student', $s->id);

            return view('scan.show', $result);
        }

        $t = Teacher::query()->with(['user', 'documents'])->where('uid', $p['uid'])->first();
        if (! $t) {
            return redirect()->route('scan')->withErrors(['uid' => 'This ID is not in the system.']);
        }
        abort_if(
            ! $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']) && (int) $t->user_id !== (int) $u->id,
            403,
            'You are not authorized to view another teacher\'s information.'
        );
        $this->audit($u->id, 'scan', 'teacher', $t->id);

        return view('scan.teacher', ['teacher' => $t, 'full' => $u->can('teachers.manage')]);
    }

    private function audit(int $userId, string $event, string $type, int $id): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $userId, 'event' => $event, 'auditable_type' => $type, 'auditable_id' => $id,
            'ip_address' => request()->ip(), 'created_at' => now(),
        ]);
    }
}
