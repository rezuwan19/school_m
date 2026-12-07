@extends('layout')
@section('title', 'Access Control & Roles')
@section('content')
<div class="page-head">
  <div>
    <h1>Access Control &amp; Role Creator</h1>
    <p class="page-head-sub">1st Admin (Super Admin) manages Principal accounts (separate from Staff), creates custom Staff roles (e.g. Peon, Librarian, Guard), and sets permissions.</p>
  </div>
  <span class="tag ok">Super Admin Only</span>
</div>

{{-- SUPER ADMIN CREATOR (1ST ADMIN) --}}
<div class="card" id="super-admin-creator">
  <div class="card-header">
    <div>
      <span class="eyebrow">1st Admin · Software / System Owner</span>
      <h2>Super Admin Accounts</h2>
      <p class="mute" style="margin-top:.15rem">Full platform access including System Updates, Principal / Director Creator, and Role Access Control. Create another Super Admin so they can manage everything too.</p>
    </div>
    <span class="tag ok num">{{ $superAdmins->count() }} Super Admin(s)</span>
  </div>

  @if ($superAdmins->isNotEmpty())
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem">
      @foreach ($superAdmins as $sa)
        <div class="inset-panel" style="display:flex;align-items:center;gap:.5rem;padding:.35rem .65rem;flex-wrap:wrap">
          <span class="tag {{ $sa->is_active ? 'ok' : 'bad' }}">{{ $sa->name }} ({{ $sa->email }})</span>
          <form method="post" action="{{ route('access.users.reset_password', $sa->id) }}" class="inline">
            @csrf
            <input type="hidden" name="mode" value="auto">
            <button type="submit" class="ghost sm">Reset password</button>
          </form>
          @if ((int) $sa->id !== (int) auth()->id())
            <form method="post" action="{{ route('access.users.toggle', $sa->id) }}" class="inline">
              @csrf
              <button type="submit" class="ghost sm">{{ $sa->is_active ? 'Disable' : 'Enable' }}</button>
            </form>
          @else
            <span class="mute" style="font-size:.75rem">You</span>
          @endif
        </div>
      @endforeach
    </div>
  @endif

  <form method="post" action="{{ route('access.super_admins.store') }}" class="row">
    @csrf
    <div><label>Super Admin Name *</label><input name="name" required placeholder="e.g. Co-Admin" style="width:100%"></div>
    <div><label>Email *</label><input type="email" name="email" required placeholder="admin2@school.edu" style="width:100%"></div>
    <div><label>Mobile</label><input name="phone" placeholder="01XXXXXXXXX" style="width:100%"></div>
    <div><label>Password * (8+ chars)</label><input type="password" name="password" required style="width:100%"></div>
    <div class="fit"><button type="submit">+ Create Super Admin</button></div>
  </form>
</div>

{{-- SEPARATE PRINCIPAL / DIRECTOR CREATOR (EXCLUDED FROM STAFF LIST) --}}
<div class="card" id="principal-creator">
  <div class="card-header">
    <div>
      <span class="eyebrow">2nd Admin · Separate Leadership Role</span>
      <h2>Principal / Director Accounts (পরিচালক)</h2>
      <p class="mute" style="margin-top:.15rem">Principal / Director accounts are managed separately here and do NOT appear inside the Staff directory.</p>
    </div>
    <span class="tag num">{{ $principals->count() }} Principal(s)</span>
  </div>

  @if ($principals->isNotEmpty())
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem">
      @foreach ($principals as $pr)
        <div class="inset-panel" style="display:flex;align-items:center;gap:.5rem;padding:.35rem .65rem;flex-wrap:wrap">
          <span class="tag {{ $pr->is_active ? 'ok' : 'bad' }}">{{ $pr->name }} ({{ $pr->email }})</span>
          <form method="post" action="{{ route('access.users.reset_password', $pr->id) }}" class="inline">
            @csrf
            <input type="hidden" name="mode" value="auto">
            <button type="submit" class="ghost sm">Reset password</button>
          </form>
          <form method="post" action="{{ route('access.users.toggle', $pr->id) }}" class="inline">
            @csrf
            <button type="submit" class="ghost sm">{{ $pr->is_active ? 'Disable' : 'Enable' }}</button>
          </form>
        </div>
      @endforeach
    </div>
  @endif

  <form method="post" action="{{ route('access.principals.store') }}" class="row">
    @csrf
    <div><label>Principal / Director Name *</label><input name="name" required placeholder="e.g. Principal Sir" style="width:100%"></div>
    <div><label>Email *</label><input type="email" name="email" required placeholder="principal@school.edu" style="width:100%"></div>
    <div><label>Mobile</label><input name="phone" placeholder="01XXXXXXXXX" style="width:100%"></div>
    <div><label>Password * (8+ chars)</label><input type="password" name="password" required style="width:100%"></div>
    <div class="fit"><button type="submit">+ Create Principal / Director</button></div>
  </form>
</div>

{{-- AUTHORIZED ATTENDANCE SCANNERS (SUPER ADMIN SELECTION ONLY) --}}
<div class="card" id="scanner-access">
  <div class="card-header">
    <div>
      <span class="eyebrow">Inbuilt &amp; Gate Barcode Scanner · Super Admin Controlled</span>
      <h2>Authorized Attendance Scanners</h2>
      <p class="mute" style="margin-top:.15rem">Teachers cannot scan attendance or view other teachers' attendance. Only Super Admins, dedicated Gate Scanner accounts below, and specific individuals you check here can open <code>/attendance/scan</code>.</p>
    </div>
    <span class="tag ok num">{{ ($scannerAccounts ?? collect())->count() }} Gate Scanner(s)</span>
  </div>

  @if (! empty($scannerAccounts) && $scannerAccounts->isNotEmpty())
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem">
      @foreach ($scannerAccounts as $sc)
        <div class="inset-panel" style="display:flex;align-items:center;gap:.5rem;padding:.35rem .65rem;flex-wrap:wrap">
          <span class="tag {{ $sc->is_active ? 'ok' : 'bad' }}">{{ $sc->name }} ({{ $sc->email }})</span>
          <form method="post" action="{{ route('access.users.reset_password', $sc->id) }}" class="inline">
            @csrf
            <input type="hidden" name="mode" value="auto">
            <button type="submit" class="ghost sm">Reset password</button>
          </form>
          <form method="post" action="{{ route('access.users.toggle', $sc->id) }}" class="inline">
            @csrf
            <button type="submit" class="ghost sm">{{ $sc->is_active ? 'Disable' : 'Enable' }}</button>
          </form>
        </div>
      @endforeach
    </div>
  @endif

  <form method="post" action="{{ route('access.scanners.store') }}" class="row" style="margin-bottom:1rem">
    @csrf
    <div><label>Dedicated Scanner Name *</label><input name="name" required placeholder="e.g. Gate Scanner 1" style="width:100%"></div>
    <div><label>Login Email *</label><input type="email" name="email" required placeholder="scanner@school.edu" style="width:100%"></div>
    <div><label>Mobile (optional)</label><input name="phone" placeholder="01XXXXXXXXX" style="width:100%"></div>
    <div><label>Password (optional — defaults to Mobile or 12345678)</label><input type="text" name="password" placeholder="8+ chars or leave blank" style="width:100%"></div>
    <div class="fit"><button type="submit" class="sec">+ Create Scanner Account</button></div>
  </form>

  @if (! empty($selectableScannerUsers) && $selectableScannerUsers->isNotEmpty())
    <div class="divider"></div>
    <form method="post" action="{{ route('access.scanner_users.sync') }}">
      @csrf
      <div style="font-weight:600;margin-bottom:.45rem">Select Individual Accounts Allowed to Operate Attendance Scanner:</div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:.4rem .85rem;max-height:260px;overflow-y:auto;padding:.5rem;border:1px solid var(--border);border-radius:10px">
        @foreach ($selectableScannerUsers as $su)
          <label class="check-label" style="font-size:.84rem">
            <input type="checkbox" name="scanner_user_ids[]" value="{{ $su->id }}" @checked($su->hasDirectPermission('attendance.scan'))>
            <span>
              <strong>{{ $su->name }}</strong>
              <span class="mute">({{ $su->roles->pluck('name')->implode(', ') ?: 'staff' }}{{ $su->teacher ? ' · ' . $su->teacher->uid : '' }})</span>
            </span>
          </label>
        @endforeach
      </div>
      <div style="margin-top:.75rem">
        <button type="submit" class="sec sm">Save Authorized Scanner Selection</button>
      </div>
    </form>
  @endif
</div>

{{-- CUSTOM STAFF ROLE CREATOR --}}
<div class="card">
  <div class="card-header">
    <div>
      <span class="eyebrow">Role Creator</span>
      <h2>Create Custom Staff Role</h2>
      <p class="mute" style="margin-top:.15rem">Add any school staff role (e.g. Peon, Office Assistant, Librarian, Lab Assistant, Security Guard). You can set its permissions below once created.</p>
    </div>
  </div>

  <form method="post" action="{{ route('access.roles.store') }}" class="row">
    @csrf
    <div style="flex:1.2"><label>Role Name *</label><input name="display_label" required placeholder="e.g. Office Assistant or Librarian" style="width:100%"></div>
    <div style="flex:2"><label>Description (optional)</label><input name="subtitle" placeholder="e.g. Handles front desk and library books" style="width:100%"></div>
    <div class="fit"><button type="submit" class="sec">+ Create Role</button></div>
  </form>
</div>

<form method="post" action="{{ route('access.update') }}">
  @csrf
  @foreach ($roles as $roleKey => $entry)
    <div class="card">
      <div class="card-header">
        <div>
          <h2 style="margin-bottom:.15rem">{{ $entry['meta']['label'] }}</h2>
          <div class="mute">{{ $entry['meta']['subtitle'] }}</div>
        </div>
        <span class="tag num">{{ count($entry['permissions']) }} enabled</span>
      </div>

      <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(250px,1fr));margin-bottom:0">
        @foreach ($groups as $groupName => $items)
          <div class="inset-panel">
            <div class="eyebrow" style="margin-bottom:.55rem">{{ $groupName }}</div>
            @foreach ($items as $permKey => $permLabel)
              <label class="check-label" style="display:flex;align-items:flex-start;gap:.45rem;margin:.38rem 0">
                <input
                  type="checkbox"
                  name="permissions[{{ $roleKey }}][]"
                  value="{{ $permKey }}"
                  @checked(in_array($permKey, $entry['permissions'], true))
                  style="margin-top:.2rem;flex-shrink:0"
                >
                <span>
                  <span style="display:block;font-weight:500;font-size:.88rem;line-height:1.3">{{ $permLabel }}</span>
                  <span class="mute" style="font-size:.75rem;font-family:var(--font-mono)">{{ $permKey }}</span>
                </span>
              </label>
            @endforeach
          </div>
        @endforeach
      </div>
    </div>
  @endforeach

  <div class="card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
    <span class="mute">Changes apply immediately to all logged-in users in these roles.</span>
    <button>Save permissions</button>
  </div>
</form>
@endsection
