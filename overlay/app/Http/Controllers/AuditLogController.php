<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $r)
    {
        $query = $this->buildFilteredQuery($r);

        if ($r->query('export') === 'csv') {
            return $this->exportCsv($query);
        }

        $today = today()->toDateString();

        $stats = [
            'total' => AuditLog::count(),
            'today' => AuditLog::whereDate('created_at', $today)->count(),
            'super_admin_today' => AuditLog::whereDate('created_at', $today)
                ->where('actor_roles', 'like', '%super_admin%')
                ->count(),
            'unique_actors_today' => AuditLog::whereDate('created_at', $today)
                ->whereNotNull('user_id')
                ->distinct('user_id')
                ->count('user_id'),
        ];

        $logs = $query->with('user.roles')->orderByDesc('id')->paginate(50)->withQueryString();

        $users = User::with('roles')->orderBy('name')->get();
        $superAdmins = User::role('super_admin')->orderBy('id')->get();
        $roles = Role::query()->where('guard_name', 'web')->orderBy('name')->pluck('name')->all();
        $events = AuditLog::query()
            ->select('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->all();

        return view('audit_logs.index', [
            'logs' => $logs,
            'stats' => $stats,
            'users' => $users,
            'superAdmins' => $superAdmins,
            'roles' => $roles,
            'events' => $events,
            'filters' => [
                'user_id' => (string) $r->query('user_id', ''),
                'role' => (string) $r->query('role', ''),
                'event' => (string) $r->query('event', ''),
                'from' => (string) $r->query('from', ''),
                'to' => (string) $r->query('to', ''),
                'q' => trim((string) $r->query('q', '')),
            ],
        ]);
    }

    private function buildFilteredQuery(Request $r): Builder
    {
        $q = AuditLog::query();

        $userId = (string) $r->query('user_id', '');
        if ($userId === 'system') {
            $q->whereNull('user_id');
        } elseif ($userId !== '' && ctype_digit($userId)) {
            $q->where('user_id', (int) $userId);
        }

        $role = trim((string) $r->query('role', ''));
        if ($role !== '') {
            $q->where(function (Builder $sub) use ($role) {
                $sub->where('actor_roles', 'like', '%' . $role . '%')
                    ->orWhereHas('user.roles', fn (Builder $rq) => $rq->where('name', $role));
            });
        }

        $event = trim((string) $r->query('event', ''));
        if ($event !== '') {
            if (str_ends_with($event, '.*')) {
                $prefix = substr($event, 0, -1);
                $q->where('event', 'like', $prefix . '%');
            } else {
                $q->where('event', $event);
            }
        }

        $from = trim((string) $r->query('from', ''));
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $q->whereDate('created_at', '>=', $from);
        }

        $to = trim((string) $r->query('to', ''));
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $q->whereDate('created_at', '<=', $to);
        }

        $search = trim((string) $r->query('q', ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $q->where(function (Builder $sub) use ($like) {
                $sub->where('event', 'like', $like)
                    ->orWhere('actor_name', 'like', $like)
                    ->orWhere('actor_email', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('url', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhere('auditable_type', 'like', $like)
                    ->orWhere('auditable_id', 'like', $like);
            });
        }

        return $q;
    }

    private function exportCsv(Builder $query): StreamedResponse
    {
        $filename = 'audit-logs-' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel rendering
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Log ID',
                'Date & Time (' . SchoolTime::timezone() . ')',
                'User ID',
                'Actor Name',
                'Actor Email',
                'Actor Roles',
                'Event',
                'Description',
                'Target',
                'Method',
                'URL',
                'IP Address',
                'Old Values (JSON)',
                'New Values (JSON)',
            ]);

            $query->with('user.roles')->orderByDesc('id')->limit(5000)->chunk(250, function ($rows) use ($out) {
                foreach ($rows as $log) {
                    $actorName = $log->actor_name ?: ($log->user?->name ?? 'System / Guest');
                    $actorEmail = $log->actor_email ?: ($log->user?->email ?? '-');
                    $actorRoles = $log->actor_roles ?: ($log->user ? $log->user->getRoleNames()->implode(', ') : '-');
                    $dt = $log->created_at
                        ? ($log->created_at->copy()->setTimezone(SchoolTime::timezone())->format('Y-m-d ') . SchoolTime::fmt($log->created_at))
                        : '-';

                    fputcsv($out, [
                        $log->id,
                        $dt,
                        $log->user_id ?? '',
                        $actorName,
                        $actorEmail,
                        $actorRoles,
                        $log->event,
                        $log->description ?? '',
                        $log->targetLabel(),
                        $log->method ?? '',
                        $log->url ?? '',
                        $log->ip_address ?? '',
                        $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '',
                        $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '',
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
