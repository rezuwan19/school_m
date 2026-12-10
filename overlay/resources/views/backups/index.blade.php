@extends('layout')
@section('title', 'System Backup & Restore')
@section('content')
<div class="page-head">
  <div>
    <h1>System Backup &amp; Restore Center</h1>
    <p class="page-head-sub">Create a single complete ZIP backup (Database + All Photos &amp; Documents). Taking a new backup automatically deletes the previous backup on the server to save space.</p>
  </div>
  <div class="page-actions">
    <a class="btn sec" href="{{ route('dashboard') }}">&larr; Dashboard</a>
  </div>
</div>

<div class="grid" style="margin-bottom:1rem">
  <div class="card">
    <span class="eyebrow">1-Click Complete Backup</span>
    <h2 style="margin:.2rem 0 .35rem">Full System Backup (ZIP)</h2>
    <p class="mute" style="font-size:.84rem;margin-bottom:.85rem">Bundles the entire database (<code>database.sql</code>) + all uploaded student/teacher photos &amp; documents into one ZIP file. Replaces the old server backup automatically.</p>
    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
      <form method="post" action="{{ route('admin.backups.store') }}" class="inline">
        @csrf
        <input type="hidden" name="mode" value="full">
        <input type="hidden" name="download_now" value="1">
        <button type="submit">Create &amp; Download Full ZIP</button>
      </form>
      <form method="post" action="{{ route('admin.backups.store') }}" class="inline">
        @csrf
        <input type="hidden" name="mode" value="full">
        <button type="submit" class="sec">Create Backup on Server</button>
      </form>
    </div>
  </div>

  <div class="card" style="border-left:4px solid var(--warn)">
    <span class="eyebrow">Disaster Recovery</span>
    <h2 style="margin:.2rem 0 .35rem">Restore from Backup ZIP</h2>
    <p class="mute" style="font-size:.84rem;margin-bottom:.75rem">Upload a previously downloaded backup <code>.zip</code> file to restore the exact database and uploaded photos/documents.</p>
    <form method="post" action="{{ route('admin.backups.restore') }}" enctype="multipart/form-data">
      @csrf
      <div style="margin-bottom:.6rem">
        <input type="file" name="backup_zip" accept=".zip" required style="width:100%">
      </div>
      <label class="check-label" style="font-size:.82rem;margin-bottom:.7rem">
        <input type="checkbox" name="confirm_restore" value="1" required>
        <span>I understand this will overwrite current database &amp; files with the uploaded backup</span>
      </label>
      <div>
        <button type="submit" class="bad-soft">Upload &amp; Restore Exact Backup</button>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2>Latest Saved Backup on Server</h2>
      <p class="mute" style="margin-top:.15rem">Only the single latest backup is kept on the server — previous backups are automatically deleted when a new one is created.</p>
    </div>
    <span class="tag num">{{ count($backups) }} file</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Backup File</th>
          <th>Contents</th>
          <th class="num">Size</th>
          <th>Created At</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($backups as $b)
          <tr>
            <td><span class="uid">{{ $b['name'] }}</span></td>
            <td><span class="tag ok">{{ $b['type'] }}</span></td>
            <td class="num"><strong>{{ $b['size_human'] }}</strong></td>
            <td class="num" style="font-size:.84rem">{{ $b['created_at'] }}</td>
            <td style="text-align:right">
              <div style="display:flex;gap:.35rem;justify-content:flex-end;flex-wrap:wrap">
                <a class="btn sm" href="{{ route('admin.backups.download', $b['name']) }}">Download ZIP</a>
                <form method="post" action="{{ route('admin.backups.restore') }}" class="inline" data-confirm="Restore the entire system from {{ $b['name'] }}? Current data will be replaced.">
                  @csrf
                  <input type="hidden" name="server_filename" value="{{ $b['name'] }}">
                  <input type="hidden" name="confirm_restore" value="1">
                  <button type="submit" class="sec sm">Restore</button>
                </form>
                <form method="post" action="{{ route('admin.backups.destroy', $b['name']) }}" class="inline" data-confirm="Delete backup {{ $b['name'] }}?">
                  @csrf @method('DELETE')
                  <button type="submit" class="bad-soft sm">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="mute">No backup on server yet. Click <strong>Create &amp; Download Full ZIP</strong> above to generate your first backup.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
