<?php

namespace App\Http\Controllers;

use App\Services\Updates\UpdateException;
use App\Services\Updates\UpdateManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class UpdateController extends Controller
{
    private function mgr(): UpdateManager
    {
        return new UpdateManager(base_path(), storage_path('app/updates'));
    }

    public function index()
    {
        $m = $this->mgr();

        return view('update.index', ['version' => $m->currentVersion(), 'backups' => $m->backups(), 'history' => $m->history(),
            'maxUpload' => ini_get('upload_max_filesize')]);
    }

    public function upload(Request $r)
    {
        $r->validate(['package' => 'required|file|mimes:zip']);
        try {
            $res = $this->mgr()->apply($r->file('package')->getRealPath());
        } catch (UpdateException $e) {
            return back()->withErrors(['package' => $e->getMessage()]);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $r->session()->put('update.pending', $res);

        return redirect()->route('update.finish');
    }

    /** নতুন ফাইল লোড হওয়ার পর আলাদা রিকোয়েস্টে মাইগ্রেশন চালানো হয় */
    public function finish(Request $r)
    {
        $res = $r->session()->pull('update.pending');
        if (! $res) {
            return redirect()->route('update.index');
        }
        $output = '';
        $ok = true;
        try {
            Artisan::call('migrate', ['--force' => true]);
            $output = Artisan::output();
            Artisan::call('optimize:clear');
        } catch (\Throwable $e) {
            $ok = false;
            $output = $e->getMessage();
        }

        return view('update.finish', ['res' => $res, 'ok' => $ok, 'output' => $output]);
    }

    public function restore(Request $r)
    {
        $r->validate(['id' => 'required|string|max:120']);
        try {
            $this->mgr()->restore($r->input('id'));
        } catch (UpdateException $e) {
            return back()->withErrors(['package' => $e->getMessage()]);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $r->session()->put('update.pending', ['name' => 'restore', 'from' => '-', 'to' => $this->mgr()->currentVersion(), 'files' => 0, 'id' => $r->input('id')]);

        return redirect()->route('update.finish');
    }
}
