@extends('layout')
@section('title', 'My Account')
@section('content')
<div class="page-head">
  <div>
    <h1>My Account &amp; Security</h1>
    <p class="page-head-sub">Update your name, login email, mobile number, and password.</p>
  </div>
  <span class="tag ok">{{ $user->getRoleNames()->implode(', ') ?: 'User' }}</span>
</div>

<div class="grid grid-2">
  <form method="post" action="{{ route('account.profile') }}" class="card">
    @csrf
    <h2>Profile &amp; Contact</h2>
    <label for="acc_name">Full Name *</label>
    <input id="acc_name" name="name" value="{{ old('name', $user->name) }}" required style="width:100%">

    <label for="acc_email" style="margin-top:.65rem">Login Email *</label>
    <input id="acc_email" type="email" name="email" value="{{ old('email', $user->email) }}" required style="width:100%">

    <label for="acc_phone" style="margin-top:.65rem">Mobile Number</label>
    <input id="acc_phone" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="01XXXXXXXXX" style="width:100%">

    <div style="margin-top:1rem">
      <button type="submit">Save Profile</button>
    </div>
  </form>

  <form method="post" action="{{ route('account.password') }}" class="card">
    @csrf
    <h2>Change Password</h2>
    <label for="acc_cur_pw">Current Password *</label>
    <input id="acc_cur_pw" type="password" name="current_password" required autocomplete="current-password" style="width:100%">

    <label for="acc_new_pw" style="margin-top:.65rem">New Password * (8+ characters)</label>
    <input id="acc_new_pw" type="password" name="new_password" required autocomplete="new-password" style="width:100%">

    <label for="acc_new_pw2" style="margin-top:.65rem">Confirm New Password *</label>
    <input id="acc_new_pw2" type="password" name="new_password_confirmation" required autocomplete="new-password" style="width:100%">

    <div style="margin-top:1rem">
      <button type="submit" class="sec">Update Password</button>
    </div>
  </form>
</div>
@endsection
