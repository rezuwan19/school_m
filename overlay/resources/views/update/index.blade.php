@extends('layout')
@section('title', 'System update')
@section('content')
<div class="page-head">
  <div>
    <h1>System update</h1>
    <p class="page-head-sub">Install verified update packages or roll back to a previous backup.</p>
  </div>
  <span class="tag num">Current version: v{{ $version }}</span>
</div>

<div class="card">
  <h2>Upload update package</h2>
  <p class="mute" style="margin-bottom:.85rem">Upload the update zip here. The system checks the files, makes a backup, installs the files and runs the database update (migrate). Upload limit: <strong class="num">{{ $maxUpload }}</strong>.</p>
  <form method="post" action="{{ route('update.upload') }}" enctype="multipart/form-data" class="row">@csrf
    <div style="flex:3"><input type="file" name="package" accept=".zip" required style="width:100%"></div>
    <div class="fit"><button>Upload and update</button></div>
  </form>
</div>

<div class="card">
  <h2>Backups (roll back)</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Date</th><th>Update</th><th class="num">Files</th><th></th></tr></thead>
      <tbody>
      @forelse ($backups as $b)
        <tr>
          <td class="num">{{ $b['created_at'] }}</td>
          <td><strong>{{ $b['name'] }}</strong>: <span class="num">v{{ $b['from'] }} &rarr; v{{ $b['to'] }}</span></td>
          <td class="num">{{ $b['files'] }}</td>
          <td style="text-align:right">
            <form method="post" action="{{ route('update.restore') }}" data-confirm="Go back to v{{ $b['from'] }}? (Database migrations are not undone.)" data-confirm-title="Roll back version" data-confirm-action="Restore v{{ $b['from'] }}" data-confirm-tone="sec">
              @csrf
              <input type="hidden" name="id" value="{{ $b['id'] }}">
              <button class="sec sm">Go back to v{{ $b['from'] }}</button>
            </form>
          </td>
        </tr>
      @empty
        <tr><td colspan="4" class="mute">No backups yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <h2>History</h2>
  <div class="table-wrap">
    <table>
      <tbody>
      @forelse ($history as $h)
        <tr>
          <td class="num" style="width:11rem">{{ $h['at'] }}</td>
          <td><span class="tag">{{ $h['action'] }}</span></td>
          <td>{{ $h['name'] ?? ($h['backup'] ?? '') }} <span class="num">{{ isset($h['from']) ? 'v' . $h['from'] . ' → ' : '' }}v{{ $h['to'] }}</span></td>
        </tr>
      @empty
        <tr><td class="mute">Nothing yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
