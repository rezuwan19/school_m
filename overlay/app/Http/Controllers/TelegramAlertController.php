<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Telegram\TelegramAlertService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TelegramAlertController extends Controller
{
    public function index(Request $r, TelegramAlertService $telegram)
    {
        abort_unless($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $date = (string) $r->query('date', today()->toDateString());
        $requestedScope = (string) $r->query('scope', '');
        $previewScope = array_key_exists($requestedScope, TelegramAlertService::SUMMARY_SCOPES)
            ? $requestedScope
            : $telegram->summaryScope();

        $summary = $telegram->buildDailySummary($date, $previewScope);

        return view('alerts.index', [
            'date' => $date,
            'summary' => $summary['stats'],
            'previewText' => strip_tags($summary['text']),
            'previewScope' => $previewScope,
            'realtimeScope' => $telegram->realtimeScope(),
            'summaryScope' => $telegram->summaryScope(),
            'realtimeScopes' => TelegramAlertService::REALTIME_SCOPES,
            'summaryScopes' => TelegramAlertService::SUMMARY_SCOPES,
            'configured' => [
                'bot_token' => $telegram->botToken() !== '',
                'principal_chat_id' => $telegram->principalChatIds(),
                'notice_chat_id' => $telegram->noticeChatIds(),
            ],
        ]);
    }

    public function updatePreferences(Request $r)
    {
        abort_unless($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate([
            'realtime_scope' => ['required', Rule::in(array_keys(TelegramAlertService::REALTIME_SCOPES))],
            'summary_scope' => ['required', Rule::in(array_keys(TelegramAlertService::SUMMARY_SCOPES))],
        ]);

        Setting::put('telegram.realtime_scope', $v['realtime_scope']);
        Setting::put('telegram.summary_scope', $v['summary_scope']);

        return back()->with('status', 'Telegram alert variations updated (' . TelegramAlertService::REALTIME_SCOPES[$v['realtime_scope']] . ' / Summary: ' . TelegramAlertService::SUMMARY_SCOPES[$v['summary_scope']] . ').');
    }

    public function sendSummary(Request $r, TelegramAlertService $telegram)
    {
        abort_unless($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate([
            'date' => 'nullable|date',
            'scope' => ['nullable', Rule::in(array_keys(TelegramAlertService::SUMMARY_SCOPES))],
        ]);
        $date = $v['date'] ?? today()->toDateString();
        $scope = $v['scope'] ?? $telegram->summaryScope();
        $res = $telegram->sendDailySummary($date, $scope);

        if ($res['sent'] > 0) {
            $label = TelegramAlertService::SUMMARY_SCOPES[$scope] ?? 'Both';

            return back()->with('status', "Daily attendance summary ({$date} · {$label}) sent to Principal/Headmaster Telegram.");
        }

        return back()->withErrors(['telegram' => implode(' ', $res['errors']) ?: 'Could not send Telegram summary.']);
    }

    public function sendTest(Request $r, TelegramAlertService $telegram)
    {
        abort_unless($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate(['target' => 'required|in:principal,notice']);
        $res = $telegram->sendTestAlert($v['target']);

        if ($res['sent'] > 0) {
            $label = $v['target'] === 'notice' ? 'School Notice Group' : 'Principal / Headmaster Alert';
            return back()->with('status', "Test alert sent to {$label}.");
        }

        return back()->withErrors(['telegram' => implode(' ', $res['errors']) ?: 'Could not send test alert.']);
    }
}
