@extends('layout')
@section('title', 'Access Control')
@section('content')
<div class="page-head">
  <div>
    <h1>Access Control</h1>
    <p class="page-head-sub">1st Admin (Super Admin) governs which capabilities are allowed for the 2nd Admin (Principal) and school staff.</p>
  </div>
  <span class="tag ok">Super Admin Only</span>
</div>

<div class="card inset-panel" style="margin-bottom:1.1rem">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem">
    <div>
      <strong>1st Admin · Super Admin (Software Provider)</strong>
      <div class="mute">Full platform access including System Updates and Role Access Control (locked).</div>
    </div>
    <span class="tag ok">Full Access</span>
  </div>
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
