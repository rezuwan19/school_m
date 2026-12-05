<?php

namespace App\Http\Controllers;

use App\Services\Telegram\TelegramAlertService;
use Illuminate\Http\Request;

class TelegramAlertController extends Controller
{
    public function index(Request $r, TelegramAlertService $telegram)
    {
        abort_unless($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $date = (string) $r->query('date', today()->toDateString());
        $summary = $telegram->buildDailySummary($date);

        return view('alerts.index', [
            'date' => $date,
            'summary' => $summary['stats'],
            'previewText' => strip_tags($summary['text']),
            'configured' => [
                'bot_token' => $telegram->botToken() !== '',
                'principal_chat_id' => $telegram->principalChatIds(),
                'notice_chat_id' => $telegram->noticeChatIds(),
            ],
        ]);
    }

    public function sendSummary(Request $r, TelegramAlertService $telegram)
    {
        abort_unless($r->user()?->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate(['date' => 'nullable|date']);
        $date = $v['date'] ?? today()->toDateString();
        $res = $telegram->sendDailySummary($date);

        if ($res['sent'] > 0) {
            return back()->with('status', "Daily attendance & absent summary ({$date}) sent to Principal/Headmaster Telegram.");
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
