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
      <label for="login-email">Email, Mobile Number, or Staff ID</label>
      <input
        id="login-email"
        type="text"
        name="email"
        value="{{ old('email') }}"
        placeholder="email@school.com, 017XXXXXXXX, or T0000042"
        required
        autofocus
        autocomplete="username"
        style="width:100%"
      >

      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:.65rem">
        <label for="login-password" style="margin:0">Password</label>
        <button type="button" id="toggleLoginPw" class="ghost sm" style="padding:.15rem .45rem;font-size:.75rem">Show</button>
      </div>
      <input id="login-password" type="password" name="password" required autocomplete="current-password" style="width:100%">

      <div style="margin-top:1.2rem">
        <button style="width:100%;padding:.68rem 1rem">Log in</button>
      </div>
    </form>

    <details style="margin-top:1rem;font-size:.82rem">
      <summary class="mute" style="cursor:pointer;font-weight:500">Forgot your password?</summary>
      <p class="mute" style="margin:.45rem 0 0;line-height:1.45">
        Ask your School Admin, Principal, or Headmaster to open your Staff profile and click <strong>Generate Temporary Password</strong>. After logging in, open <strong>My Account &amp; Password</strong> to set your own password.
      </p>
    </details>
  </div>
</div>

<script>
(function () {
  const btn = document.getElementById('toggleLoginPw');
  const inp = document.getElementById('login-password');
  btn?.addEventListener('click', () => {
    if (!inp) return;
    const show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
  });
})();
</script>
@endsection
