@extends('layout')
@section('title', 'Biometric Devices')
@section('content')
<div class="page-head">
  <div>
    <h1>Biometric Devices</h1>
    <p class="page-head-sub">Manage ZKTeco SenseFace 2A terminals, ADMS TA Push tokens, live Online/Offline status (threshold: {{ $offlineMinutes }} min), and communication logs.</p>
  </div>
</div>

@include('biometric._subnav')

@if (session('rotated_token_value'))
  <div class="card" style="border-left:4px solid #16a34a;margin-bottom:1rem">
    <strong>New Push Token (copy now — shown once):</strong>
    <div style="margin-top:.4rem">
      <code style="font-size:.95rem;padding:.35rem .55rem;background:rgba(0,0,0,.06);border-radius:6px;user-select:all">{{ session('rotated_token_value') }}</code>
    </div>
    <p class="mute" style="margin-top:.4rem;font-size:.82rem">Send via header <code>X-Biometric-Token</code> or query parameter <code>?token=...</code> if configured on proxy/device.</p>
  </div>
@endif

<div class="card inset-panel" style="margin-bottom:1rem">
  <span class="eyebrow">ZKTeco SenseFace 2A · ADMS / TA Push Setup Guide</span>
  <h2 style="margin:.2rem 0 .35rem">Device Cloud Server Configuration</h2>
  <div class="row" style="gap:.75rem">
    <div>
      <div class="mute" style="font-size:.8rem">Server Mode</div>
      <strong>ADMS / TA Push (HTTP/HTTPS)</strong>
    </div>
    <div>
      <div class="mute" style="font-size:.8rem">Server Domain / IP</div>
      <code class="num">{{ $admsHost }}</code>
    </div>
    <div>
      <div class="mute" style="font-size:.8rem">Server Port</div>
      <code class="num">{{ $admsPort }}</code>
    </div>
    <div>
      <div class="mute" style="font-size:.8rem">ADMS Endpoint</div>
      <code class="num">{{ $admsEndpoint }}</code>
    </div>
  </div>
  <p class="mute" style="margin-top:.5rem;font-size:.82rem">Register the device Serial Number (SN) below before enabling Cloud Server Push on the terminal. Unregistered or disabled serial numbers are rejected and logged below.</p>
</div>

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <div>
      <span class="eyebrow">Register Terminal</span>
      <h2>Add Biometric Device</h2>
    </div>
  </div>
  <form method="post" action="{{ route('admin.biometric.devices.store') }}" class="row">
    @csrf
    <div>
      <label for="dev_name">Device Name *</label>
      <input id="dev_name" name="name" value="{{ old('name') }}" placeholder="e.g. Main Gate SenseFace 2A" required style="width:100%">
    </div>
    <div>
      <label for="dev_sn">Serial Number (SN) *</label>
      <input id="dev_sn" name="serial_number" value="{{ old('serial_number') }}" placeholder="e.g. SF2A00112233" required style="width:100%">
    </div>
    <div>
      <label for="dev_location">Location</label>
      <input id="dev_location" name="location" value="{{ old('location') }}" placeholder="e.g. Teachers Room" style="width:100%">
    </div>
    <div>
      <label for="dev_model">Model</label>
      <input id="dev_model" name="model" value="{{ old('model', 'ZKTeco SenseFace 2A') }}" style="width:100%">
    </div>
    <div>
      <label for="dev_token">Optional Push Token</label>
      <input id="dev_token" name="push_token" value="{{ old('push_token') }}" placeholder="Leave blank for SN-only" style="width:100%">
    </div>
    <div class="fit" style="align-self:end">
      <button type="submit">+ Register Device</button>
    </div>
  </form>
</div>

<div class="card" style="margin-bottom:1rem">
  <div class="card-header">
    <h2>Registered Devices</h2>
    <span class="tag num">{{ $devices->count() }} device(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Device</th>
          <th>Serial Number</th>
          <th>Connection</th>
          <th>Last Seen / IP</th>
          <th>Status</th>
          <th>Stats</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($devices as $dev)
          @php
            $conn = $dev->connectionStatus($offlineMinutes);
            $connTag = $conn === 'online' ? 'ok' : ($conn === 'offline' ? 'bad' : 'warn');
          @endphp
          <tr>
            <td>
              <strong>{{ $dev->name }}</strong>
              <div class="mute" style="font-size:.78rem">{{ $dev->model }}@if ($dev->location) &middot; {{ $dev->location }}@endif</div>
            </td>
            <td><span class="uid">{{ $dev->serial_number }}</span></td>
            <td><span class="tag {{ $connTag }}">{{ ucfirst($conn) }}</span></td>
            <td class="num" style="font-size:.82rem">
              {{ $dev->last_seen_at ? \App\Support\SchoolTime::fmtDateTime($dev->last_seen_at, true) : 'Never' }}
              @if ($dev->ip_address)<div class="mute">{{ $dev->ip_address }}</div>@endif
            </td>
            <td>
              <span class="tag {{ $dev->is_enabled ? 'ok' : 'bad' }}">{{ $dev->is_enabled ? 'Active' : 'Disabled' }}</span>
              @if ($dev->push_token)<span class="tag" style="margin-left:.2rem">Token</span>@endif
            </td>
            <td class="num" style="font-size:.82rem">
              {{ $dev->raw_logs_count }} punches<br>
              <span class="mute">{{ $dev->user_mappings_count }} mapped</span>
            </td>
            <td style="text-align:right">
              <div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.3rem">
                <form method="post" action="{{ route('admin.biometric.devices.toggle', $dev->id) }}" class="inline">
                  @csrf
                  <button type="submit" class="sec sm">{{ $dev->is_enabled ? 'Disable' : 'Enable' }}</button>
                </form>
                <form method="post" action="{{ route('admin.biometric.devices.rotate_token', $dev->id) }}" class="inline">
                  @csrf
                  <button type="submit" class="sec sm">Rotate Token</button>
                </form>
                @if ($dev->push_token)
                  <form method="post" action="{{ route('admin.biometric.devices.rotate_token', $dev->id) }}" class="inline">
                    @csrf
                    <input type="hidden" name="clear" value="1">
                    <button type="submit" class="bad-soft sm">Clear Token</button>
                  </form>
                @endif
                <details style="display:inline-block;text-align:left">
                  <summary class="btn sec sm" style="list-style:none;cursor:pointer">Edit</summary>
                  <form method="post" action="{{ route('admin.biometric.devices.update', $dev->id) }}" class="inset-panel" style="margin-top:.35rem;display:flex;flex-wrap:wrap;gap:.35rem">
                    @csrf @method('PUT')
                    <input name="name" value="{{ $dev->name }}" required style="width:150px">
                    <input name="serial_number" value="{{ $dev->serial_number }}" required style="width:130px">
                    <input name="location" value="{{ $dev->location }}" placeholder="Location" style="width:130px">
                    <button type="submit" class="sm">Save</button>
                  </form>
                </details>
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="7" class="mute">No biometric devices registered yet.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2>Recent Device Communication Logs</h2>
    <form method="get" action="{{ route('admin.biometric.devices.index') }}" class="row" style="gap:.4rem;margin:0">
      <select name="device_id" style="padding:.25rem .45rem;font-size:.82rem">
        <option value="">All Devices</option>
        @foreach ($devices as $d)
          <option value="{{ $d->id }}" @selected(($filters['device_id'] ?? '') == $d->id)>{{ $d->name }}</option>
        @endforeach
      </select>
      <select name="http_status" style="padding:.25rem .45rem;font-size:.82rem">
        <option value="">All Status</option>
        <option value="200" @selected(($filters['http_status'] ?? '') === '200')>200 OK</option>
        <option value="400" @selected(($filters['http_status'] ?? '') === '400')>400 Bad Request</option>
        <option value="401" @selected(($filters['http_status'] ?? '') === '401')>401 Unauthorized</option>
        <option value="403" @selected(($filters['http_status'] ?? '') === '403')>403 Forbidden</option>
      </select>
      <input type="date" name="date" value="{{ $filters['date'] ?? '' }}" style="padding:.25rem .45rem;font-size:.82rem">
      <button type="submit" class="sec sm">Filter</button>
    </form>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Time</th>
          <th>Serial</th>
          <th>Endpoint</th>
          <th>Status</th>
          <th>IP</th>
          <th>Summary / Error</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($logs as $log)
          <tr>
            <td class="num" style="font-size:.8rem">{{ \App\Support\SchoolTime::fmtDateTime($log->created_at, true) }}</td>
            <td><span class="uid">{{ $log->serial_number }}</span></td>
            <td class="num" style="font-size:.8rem">{{ $log->method }} {{ $log->endpoint }}</td>
            <td><span class="tag {{ $log->http_status === 200 ? 'ok' : 'bad' }}">{{ $log->http_status }}</span></td>
            <td class="num" style="font-size:.8rem">{{ $log->ip_address ?? '-' }}</td>
            <td style="font-size:.82rem">
              {{ $log->summary ?? '-' }}
              @if ($log->error_message)<div class="mute" style="color:#b91c1c">{{ $log->error_message }}</div>@endif
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="mute">No device logs found.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
