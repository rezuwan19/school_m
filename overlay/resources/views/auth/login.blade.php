@extends('layout')
@section('title', 'Log in')
@section('content')
<div class="auth-wrap">
  <div class="card" style="padding:1.8rem 1.65rem">
    <div class="auth-header">
      <div class="auth-icon" aria-hidden="true">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2 8l10 5 10-5-10-5Z"/><path d="M6 10.5V16c0 1.8 2.7 3 6 3s6-1.2 6-3v-5.5"/></svg>
      </div>
      <h1>Log in</h1>
      <p class="page-head-sub">{{ \App\Models\Setting::get('school.name', 'School SMS') }}</p>
    </div>
    <form method="post" action="{{ route('login') }}">
      @csrf
      <label for="login-email">Email</label>
      <input id="login-email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" style="width:100%">
      <label for="login-password">Password</label>
      <input id="login-password" type="password" name="password" required autocomplete="current-password" style="width:100%">
      <div style="margin-top:1.2rem">
        <button style="width:100%;padding:.68rem 1rem">Log in</button>
      </div>
    </form>
  </div>
</div>
@endsection
