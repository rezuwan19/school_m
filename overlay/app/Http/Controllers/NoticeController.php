<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use Illuminate\Http\Request;

class NoticeController extends Controller
{
    public function index()
    {
        return view('notices.index', ['notices' => Notice::latestFirst(50)]);
    }

    public function store(Request $r)
    {
        $v = $r->validate(['title' => 'required|string|max:200', 'body' => 'required|string|max:5000', 'published_on' => 'nullable|date']);
        Notice::create(['title' => $v['title'], 'body' => $v['body'], 'published_on' => $v['published_on'] ?? today()->toDateString(), 'created_by' => $r->user()->id]);

        return back()->with('status', 'Notice published.');
    }

    public function destroy(Notice $notice)
    {
        $notice->delete();

        return back()->with('status', 'Notice deleted.');
    }
}
