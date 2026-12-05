<?php

namespace App\Http\Controllers;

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
        $notice->delete();

        return back()->with('status', 'Notice deleted.');
    }
}
