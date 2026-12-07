@extends('layout')
@section('title', 'My Account & Password')
@section('content')
<div class="page-head">
  <div>
    <h1>My Account &amp; Password</h1>
    <p class="page-head-sub">Update your name, login email, mobile number, and change your password anytime.</p>
  </div>
  <span class="tag ok">{{ $user->getRoleNames()->implode(', ') ?: 'User' }}</span>
</div>

@if ($user->teacher)
  <div class="card" style="padding:.95rem 1.15rem">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.65rem">
      <div>
        <div class="eyebrow">Full Staff Profile, Photo &amp; Documents (A to Z)</div>
        <div style="margin-top:.25rem;font-size:.9rem">
          You can log in using your <strong>Email</strong> (<span class="num">{{ $user->email }}</span>)@if ($user->phone || $user->teacher->phone), <strong>Mobile</strong> (<span class="num">{{ $user->phone ?: $user->teacher->phone }}</span>)@endif, <strong>Staff ID</strong> (<span class="uid">{{ $user->teacher->uid }}</span>), or <strong>Employee No.</strong> (<span class="num">{{ $user->teacher->employee_no }}</span>).
        </div>
        <div class="mute" style="font-size:.82rem;margin-top:.2rem">Update your passport photo, NID, qualification, address, emergency contact &amp; all details from <strong>My Full Profile</strong> (published upon Headmaster / Principal / Super Admin approval).</div>
      </div>
      @if (Route::has('my_profile.edit'))
        <a class="btn sm" href="{{ route('my_profile.edit') }}">Edit Full Profile &amp; Photo &rarr;</a>
      @endif
    </div>
  </div>
@endif

<div class="grid grid-2">
  <form method="post" action="{{ route('account.profile') }}" class="card">
    @csrf
    <h2>Profile &amp; Contact</h2>
    <label for="acc_name">Full Name *</label>
    <input id="acc_name" name="name" value="{{ old('name', $user->name) }}" required style="width:100%">

    <label for="acc_email" style="margin-top:.65rem">Login Email *</label>
    <input id="acc_email" type="email" name="email" value="{{ old('email', $user->email) }}" required style="width:100%">

    <label for="acc_phone" style="margin-top:.65rem">Mobile Number</label>
    <input id="acc_phone" name="phone" value="{{ old('phone', $user->phone ?: $user->teacher?->phone) }}" placeholder="01XXXXXXXXX" style="width:100%">

    <div style="margin-top:1rem">
      <button type="submit">Save Profile</button>
    </div>
  </form>

  <form method="post" action="{{ route('account.password') }}" class="card" id="change-password">
    @csrf
    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem">
      <h2 style="margin:0">Change Password</h2>
      <label class="check-label" style="font-size:.8rem;margin:0">
        <input type="checkbox" id="showAccPwToggle">
        <span>Show passwords</span>
      </label>
    </div>

    <label for="acc_cur_pw" style="margin-top:.65rem">Current Password *</label>
    <input id="acc_cur_pw" type="password" name="current_password" data-acc-pw required autocomplete="current-password" style="width:100%">

    <label for="acc_new_pw" style="margin-top:.65rem">New Password * (8+ characters)</label>
    <input id="acc_new_pw" type="password" name="new_password" data-acc-pw minlength="8" required autocomplete="new-password" style="width:100%">

    <label for="acc_new_pw2" style="margin-top:.65rem">Confirm New Password *</label>
    <input id="acc_new_pw2" type="password" name="new_password_confirmation" data-acc-pw minlength="8" required autocomplete="new-password" style="width:100%">

    <div style="margin-top:1rem">
      <button type="submit">Update Password</button>
    </div>
  </form>
</div>

<script>
(function () {
  const toggle = document.getElementById('showAccPwToggle');
  toggle?.addEventListener('change', () => {
    const type = toggle.checked ? 'text' : 'password';
    document.querySelectorAll('[data-acc-pw]').forEach((el) => { el.type = type; });
  });
})();
</script>
@endsection
