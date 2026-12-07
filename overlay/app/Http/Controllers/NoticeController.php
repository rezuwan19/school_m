<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Notice;
use App\Services\Telegram\TelegramAlertService;
use Illuminate\Http\Request;

class NoticeController extends Controller
{
    public function index()
    {
        return view('notices.index', ['notices' => Notice::latestFirst(50)]);
    }

    public function store(Request $r, TelegramAlertService $telegram)
    {
        $v = $r->validate(['title' => 'required|string|max:200', 'body' => 'required|string|max:5000', 'published_on' => 'nullable|date']);
        $notice = Notice::create(['title' => $v['title'], 'body' => $v['body'], 'published_on' => $v['published_on'] ?? today()->toDateString(), 'created_by' => $r->user()->id]);

        AuditLog::record(
            'notice.created',
            $notice,
            null,
            ['title' => $notice->title, 'published_on' => (string) $notice->published_on],
            $r->user()->id,
            $r->ip(),
            "Published notice '{$notice->title}'"
        );

        $msg = 'Notice published.';
        if ($r->boolean('send_telegram', true) && $telegram->botToken() !== '' && $telegram->noticeChatIds() !== '') {
            $res = $telegram->publishNotice($notice);
            if ($res['sent'] > 0) {
                $msg .= ' Sent to School Telegram Group.';
            } elseif ($res['failed'] > 0) {
                $msg .= ' (Telegram broadcast failed — check Alert Board/Settings.)';
            }
        }

        return back()->with('status', $msg);
    }

    public function destroy(Notice $notice)
    {
        AuditLog::record(
            'notice.deleted',
            $notice,
            ['title' => $notice->title, 'published_on' => (string) $notice->published_on],
            null,
            auth()->id(),
            request()?->ip(),
            "Deleted notice '{$notice->title}'"
        );
        $notice->delete();

        return back()->with('status', 'Notice deleted.');
    }
}
