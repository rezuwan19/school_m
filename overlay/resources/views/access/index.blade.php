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

<div class="card inset-panel" style="margin-bottom:1.1rem">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem">
    <div>
      <strong>1st Admin · Super Admin (Software Provider)</strong>
      <div class="mute">Full platform access including System Updates, Principal Creator, and Role Access Control (locked).</div>
    </div>
    <span class="tag ok">Full Access</span>
  </div>
</div>

{{-- SEPARATE PRINCIPAL CREATOR (EXCLUDED FROM STAFF LIST) --}}
<div class="card">
  <div class="card-header">
    <div>
      <span class="eyebrow">Separate Leadership Role</span>
      <h2>Principal Accounts (2nd Admin)</h2>
      <p class="mute" style="margin-top:.15rem">Principal accounts are managed separately here and do NOT appear inside the Staff directory.</p>
    </div>
    <span class="tag num">{{ $principals->count() }} Principal(s)</span>
  </div>

  @if ($principals->isNotEmpty())
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem">
      @foreach ($principals as $pr)
        <span class="tag ok">{{ $pr->name }} ({{ $pr->email }})</span>
      @endforeach
    </div>
  @endif

  <form method="post" action="{{ route('access.principals.store') }}" class="row">
    @csrf
    <div><label>Principal Name *</label><input name="name" required placeholder="e.g. Principal Sir" style="width:100%"></div>
    <div><label>Email *</label><input type="email" name="email" required placeholder="principal@school.edu" style="width:100%"></div>
    <div><label>Mobile</label><input name="phone" placeholder="01XXXXXXXXX" style="width:100%"></div>
    <div><label>Password * (8+ chars)</label><input type="password" name="password" required style="width:100%"></div>
    <div class="fit"><button type="submit">+ Create Principal</button></div>
  </form>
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
