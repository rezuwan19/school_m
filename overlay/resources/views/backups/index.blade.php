@extends('layout')
@section('title', 'System Backups')
@section('content')
<div class="page-head">
  <div>
    <h1>System Backup Center</h1>
    <p class="page-head-sub">Create, download, and manage database and document backups. Automatic daily database backup runs at 02:00 AM (retains latest {{ $maxRetained }} backups).</p>
  </div>
  <div class="page-actions">
    <a class="btn sec" href="{{ route('dashboard') }}">&larr; Dashboard</a>
  </div>
</div>

<div class="grid" style="margin-bottom:1rem">
  <div class="card">
    <span class="eyebrow">Quick Backup</span>
    <h2 style="margin:.2rem 0 .35rem">Database Backup (SQL{{ $zipAvailable ? ' ZIP' : '' }})</h2>
    <p class="mute" style="font-size:.84rem;margin-bottom:.85rem">Fast snapshot of all students, teachers, fees, attendance, biometric logs, and settings.</p>
    <form method="post" action="{{ route('admin.backups.store') }}">
      @csrf
      <input type="hidden" name="mode" value="db">
      <button type="submit">+ Create Database Backup Now</button>
    </form>
  </div>

  <div class="card">
    <span class="eyebrow">Complete Archive</span>
    <h2 style="margin:.2rem 0 .35rem">Full Backup (Database + Photos &amp; Docs)</h2>
    <p class="mute" style="font-size:.84rem;margin-bottom:.85rem">Includes the complete database dump plus all uploaded student/teacher photos and documents.</p>
    <form method="post" action="{{ route('admin.backups.store') }}">
      @csrf
      <input type="hidden" name="mode" value="full">
      <button type="submit" class="sec">+ Create Full Backup Now</button>
    </form>
  </div>

  <div class="card stat-card">
    <div class="stat-label">Stored Backups</div>
    <div class="stat num">{{ count($backups) }}</div>
    <div class="mute num">Total size: {{ $totalSizeHuman }} &middot; Auto-keeps latest {{ $maxRetained }}</div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2>Available Backups</h2>
    <span class="tag num">{{ count($backups) }} archive(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Backup File</th>
          <th>Type</th>
          <th class="num">Size</th>
          <th>Created At</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($backups as $b)
          <tr>
            <td><span class="uid">{{ $b['name'] }}</span></td>
            <td><span class="tag {{ str_contains($b['type'], 'Full') ? 'ok' : '' }}">{{ $b['type'] }}</span></td>
            <td class="num"><strong>{{ $b['size_human'] }}</strong></td>
            <td class="num" style="font-size:.84rem">{{ $b['created_at'] }}</td>
            <td style="text-align:right">
              <div style="display:flex;gap:.35rem;justify-content:flex-end;flex-wrap:wrap">
                <a class="btn sm" href="{{ route('admin.backups.download', $b['name']) }}">Download</a>
                <form method="post" action="{{ route('admin.backups.destroy', $b['name']) }}" class="inline" data-confirm="Delete backup {{ $b['name'] }} permanently?">
                  @csrf @method('DELETE')
                  <button type="submit" class="bad-soft sm">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="mute">No backups created yet. Click "Create Database Backup Now" above to generate your first backup.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
