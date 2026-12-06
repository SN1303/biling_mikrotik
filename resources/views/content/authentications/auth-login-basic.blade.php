@php
$configData = Helper::appClasses();
$customizerHidden = 'customizer-hide';
@endphp

@extends('layouts/blankLayout')

@section('title', 'Login - KNS Billing')

@section('vendor-style')
<link rel="stylesheet" href="{{asset('assets/vendor/libs/@form-validation/umd/styles/index.min.css')}}" />
@endsection

@section('page-style')
<style>
  :root {
    --kns-bg: #0b1120;
    --kns-surface: #111a2e;
    --kns-border: rgba(148, 163, 184, 0.14);
    --kns-text: #e8edf6;
    --kns-muted: #93a1b8;
    --kns-field: rgba(148, 163, 184, 0.06);
    --kns-accent: #2563eb;
    --kns-accent-2: #0ea5e9;
    --kns-ring: rgba(37, 99, 235, 0.28);
  }

  .kns-login {
    display: flex;
    min-height: 100vh;
    width: 100%;
    background: var(--kns-bg);
    color: var(--kns-text);
    overflow: hidden;
    color-scheme: dark; /* teks bawaan input/autofill browser ikut terang */
  }

  /* ---- Brand aside (desktop) ---- */
  .kns-login__aside {
    position: relative;
    display: none;
    flex-direction: column;
    width: 44%;
    max-width: 560px;
    padding: 2.75rem 3rem;
    color: #fff;
    background:
      radial-gradient(120% 120% at 100% 0%, rgba(14, 165, 233, 0.55) 0%, rgba(14, 165, 233, 0) 55%),
      linear-gradient(150deg, #1e3a8a 0%, #1d4ed8 48%, #0b2a6b 100%);
    overflow: hidden;
  }
  .kns-login__rings {
    position: absolute;
    right: -140px;
    top: -120px;
    width: 520px;
    height: 520px;
    opacity: 0.5;
    pointer-events: none;
  }
  .kns-login__aside > :not(.kns-login__rings) { position: relative; z-index: 1; }
  .kns-aside__body { align-self: center; padding-block: 2rem; }

  .kns-brand { display: inline-flex; align-items: center; gap: 0.75rem; text-decoration: none; }
  .kns-brand__mark {
    display: flex; align-items: center; justify-content: center;
    width: 44px; height: 44px; border-radius: 12px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.22);
    color: #fff;
  }
  .kns-brand__mark i { font-size: 24px; line-height: 1; }
  .kns-brand__name { color: #fff; font-weight: 800; font-size: 1.15rem; letter-spacing: -0.02em; line-height: 1.1; }
  .kns-brand__sub { display: block; font-size: 0.66rem; letter-spacing: 0.1em; text-transform: uppercase; color: rgba(255, 255, 255, 0.7); margin-top: 2px; }

  .kns-aside__headline { font-size: clamp(1.55rem, 2.2vw, 1.9rem); font-weight: 800; letter-spacing: -0.025em; line-height: 1.2; margin: 0 0 0.85rem; max-width: 28ch; }
  .kns-aside__lead { color: rgba(255, 255, 255, 0.78); font-size: 1rem; line-height: 1.6; max-width: 34ch; margin: 0; }

  .kns-aside__list { list-style: none; margin: 1.75rem 0 0; padding: 0; display: grid; gap: 0.9rem; }
  .kns-aside__list li { display: flex; align-items: center; gap: 0.85rem; color: rgba(255, 255, 255, 0.92); font-size: 0.94rem; }
  .kns-aside__list i { display: flex; align-items: center; justify-content: center; flex: 0 0 34px; width: 34px; height: 34px; border-radius: 9px; background: rgba(255, 255, 255, 0.12); font-size: 19px; }

  .kns-aside__foot { font-size: 0.78rem; color: rgba(255, 255, 255, 0.6); letter-spacing: 0.02em; }

  /* ---- Form side ---- */
  .kns-login__main {
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1.25rem;
  }
  .kns-card { width: 100%; max-width: 400px; }

  .kns-card__brand { display: flex; justify-content: center; margin-bottom: 1.75rem; }
  .kns-card__brand .kns-brand__name { color: var(--kns-text); }
  .kns-card__brand .kns-brand__mark {
    background: linear-gradient(135deg, var(--kns-accent), var(--kns-accent-2));
    border-color: transparent;
  }
  .kns-card__brand .kns-brand__sub { color: var(--kns-muted); }

  .kns-card__title { font-size: 1.5rem; font-weight: 800; letter-spacing: -0.02em; margin: 0 0 0.4rem; color: var(--kns-text); }
  .kns-card__desc { color: var(--kns-muted); font-size: 0.92rem; line-height: 1.55; margin: 0 0 1.75rem; }

  .kns-login .kns-field { margin-bottom: 1.15rem; }
  .kns-login .kns-label { display: block; font-size: 0.82rem; font-weight: 600; color: var(--kns-text); margin-bottom: 0.45rem; }

  .kns-login .form-control {
    background: var(--kns-field);
    border: 1px solid var(--kns-border);
    color: var(--kns-text);
    border-radius: 11px;
    padding: 0.72rem 0.95rem;
    font-size: 0.95rem;
    height: auto;
    box-shadow: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
  }
  .kns-login .form-control::placeholder { color: #64748b; -webkit-text-fill-color: #64748b; }
  .kns-login .form-control:focus {
    background: rgba(148, 163, 184, 0.09);
    border-color: var(--kns-accent);
    box-shadow: 0 0 0 3px var(--kns-ring);
    color: var(--kns-text);
  }
  .kns-login .form-control.is-invalid { border-color: #f05252; }

  .kns-login .input-group { position: relative; display: flex; }
  .kns-login .input-group .form-control { border-top-right-radius: 0; border-bottom-right-radius: 0; border-right: 0; flex: 1 1 auto; }
  .kns-login .kns-eye {
    display: flex; align-items: center; justify-content: center;
    width: 46px;
    background: var(--kns-field);
    border: 1px solid var(--kns-border);
    border-left: 0;
    border-radius: 0 11px 11px 0;
    color: var(--kns-muted);
    cursor: pointer;
    transition: color 0.15s ease;
  }
  .kns-login .input-group:focus-within .kns-eye,
  .kns-login .input-group:focus-within .form-control { border-color: var(--kns-accent); }
  .kns-login .kns-eye:hover { color: var(--kns-text); }
  .kns-login .kns-eye i { font-size: 19px; }

  .kns-error { color: #fca5a5; font-size: 0.8rem; margin-top: 0.4rem; }

  .kns-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.5rem; }
  .kns-check { display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer; user-select: none; }
  .kns-check input { width: 1rem; height: 1rem; accent-color: var(--kns-accent); cursor: pointer; }
  .kns-check span { font-size: 0.85rem; color: var(--kns-muted); }

  .kns-submit {
    display: flex; align-items: center; justify-content: center; gap: 0.5rem;
    width: 100%;
    padding: 0.8rem 1rem;
    border: 0;
    border-radius: 11px;
    font-size: 0.98rem;
    font-weight: 700;
    letter-spacing: 0.01em;
    color: #fff;
    background: linear-gradient(135deg, var(--kns-accent), var(--kns-accent-2));
    box-shadow: 0 10px 24px -8px rgba(37, 99, 235, 0.6);
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
  }
  .kns-submit i { font-size: 20px; }
  .kns-submit:hover { filter: brightness(1.05); box-shadow: 0 14px 30px -8px rgba(37, 99, 235, 0.7); transform: translateY(-1px); }
  .kns-submit:active { transform: translateY(0); }
  .kns-submit:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--kns-ring); }

  .kns-alert {
    display: flex; align-items: flex-start; gap: 0.6rem;
    padding: 0.7rem 0.85rem;
    margin-bottom: 1.35rem;
    border-radius: 11px;
    background: rgba(240, 82, 82, 0.1);
    border: 1px solid rgba(240, 82, 82, 0.32);
    color: #fca5a5;
    font-size: 0.85rem;
    line-height: 1.45;
  }
  .kns-alert i { font-size: 18px; margin-top: 1px; flex: 0 0 auto; }

  .kns-foot { display: flex; align-items: center; justify-content: center; gap: 0.4rem; margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid var(--kns-border); color: var(--kns-muted); font-size: 0.78rem; }
  .kns-foot i { font-size: 15px; }

  /* Browser surfaces */
  .kns-login ::selection { background: rgba(37, 99, 235, 0.35); color: #fff; }
  .kns-login .form-control,
  .kns-login .form-control:focus { caret-color: var(--kns-accent-2); -webkit-text-fill-color: var(--kns-text); }
  .kns-login input:-webkit-autofill,
  .kns-login input:-webkit-autofill:hover,
  .kns-login input:-webkit-autofill:focus {
    -webkit-text-fill-color: var(--kns-text);
    -webkit-box-shadow: 0 0 0 1000px #121c32 inset;
    caret-color: var(--kns-text);
    transition: background-color 9999s ease-in-out 0s;
  }

  /* Entrance */
  @keyframes knsRise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: translateY(0); } }
  .kns-card { animation: knsRise 0.5s cubic-bezier(0.22, 1, 0.36, 1) both; }

  @media (min-width: 992px) {
    .kns-login__aside { display: grid; grid-template-rows: auto 1fr auto; }
    .kns-card__brand { display: none; }
    .kns-login__main { padding: 2rem 2.5rem; }
  }

  @media (prefers-reduced-motion: reduce) {
    .kns-card, .kns-submit { animation: none; transition: none; }
  }
</style>
@endsection

@section('vendor-script')
<script src="{{asset('assets/vendor/libs/@form-validation/umd/bundle/popular.min.js')}}"></script>
<script src="{{asset('assets/vendor/libs/@form-validation/umd/plugin-bootstrap5/index.min.js')}}"></script>
<script src="{{asset('assets/vendor/libs/@form-validation/umd/plugin-auto-focus/index.min.js')}}"></script>
@endsection

@section('page-script')
<script src="{{asset('assets/js/pages-auth.js')}}"></script>
<script>
  (function () {
    var group = document.querySelector('.kns-password');
    if (!group) return;
    var input = group.querySelector('input');
    var toggle = group.querySelector('.kns-eye');
    var icon = toggle.querySelector('i');
    function flip() {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      icon.className = show ? 'mdi mdi-eye-outline' : 'mdi mdi-eye-off-outline';
      toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    }
    toggle.addEventListener('click', flip);
    toggle.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); flip(); }
    });
  })();
</script>
@endsection

@section('content')
<div class="kns-login">

  <!-- Brand panel (desktop) -->
  <aside class="kns-login__aside">
    <svg class="kns-login__rings" viewBox="0 0 520 520" fill="none" aria-hidden="true">
      <g stroke="rgba(255,255,255,0.5)" stroke-width="1.2">
        <circle cx="260" cy="260" r="70" />
        <circle cx="260" cy="260" r="130" />
        <circle cx="260" cy="260" r="190" />
        <circle cx="260" cy="260" r="250" />
      </g>
      <g fill="rgba(255,255,255,0.85)">
        <circle cx="260" cy="260" r="7" />
        <circle cx="390" cy="260" r="4" />
        <circle cx="260" cy="70" r="4" />
        <circle cx="168" cy="352" r="4" />
        <circle cx="352" cy="352" r="3.5" />
      </g>
    </svg>

    <a href="{{url('/')}}" class="kns-brand">
      <span class="kns-brand__mark"><i class="mdi mdi-access-point-network"></i></span>
      <span>
        <span class="kns-brand__name">KNS NET</span>
        <span class="kns-brand__sub">Billing &amp; Management</span>
      </span>
    </a>

    <div class="kns-aside__body">
      <h1 class="kns-aside__headline">Kelola jaringan &amp; tagihan pelanggan dalam satu sistem.</h1>
      <p class="kns-aside__lead">Platform internal KNS NET untuk operator, teknisi, dan kolektor.</p>
      <ul class="kns-aside__list">
        <li><i class="mdi mdi-shield-lock-outline"></i> Akses aman khusus staf internal</li>
        <li><i class="mdi mdi-map-marker-radius-outline"></i> Pantau ODC, ODP &amp; status pelanggan</li>
        <li><i class="mdi mdi-cash-multiple"></i> Tagihan &amp; pembayaran terpusat</li>
      </ul>
    </div>

    <div class="kns-aside__foot">&copy; {{ date('Y') }} KNS NET &middot; Billing &amp; Management</div>
  </aside>

  <!-- Form -->
  <main class="kns-login__main">
    <div class="kns-card">

      <div class="kns-card__brand">
        <a href="{{url('/')}}" class="kns-brand">
          <span class="kns-brand__mark"><i class="mdi mdi-access-point-network"></i></span>
          <span>
            <span class="kns-brand__name">KNS NET</span>
            <span class="kns-brand__sub">Billing &amp; Management</span>
          </span>
        </a>
      </div>

      <h2 class="kns-card__title">Masuk ke Sistem</h2>
      <p class="kns-card__desc">Masukkan email atau username staf untuk mengakses dashboard.</p>

      @if (session('error'))
      <div class="kns-alert" role="alert">
        <i class="mdi mdi-alert-circle-outline"></i>
        <div>{{ session('error') }}</div>
      </div>
      @endif

      <form id="formAuthentication" action="{{ route('auth.login') }}" method="POST">
        @csrf
        <div class="mb-3 kns-field">
          <label class="kns-label" for="email">Email atau Username</label>
          <input type="text" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" placeholder="Email atau username" required autofocus>
          @error('email') <div class="kns-error">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3 kns-field kns-password">
          <label class="kns-label" for="password">Password</label>
          <div class="input-group">
            <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" placeholder="Password akun" required aria-describedby="password-toggle">
            <span class="kns-eye" id="password-toggle" role="button" tabindex="0" aria-label="Tampilkan password"><i class="mdi mdi-eye-off-outline"></i></span>
          </div>
          @error('password') <div class="kns-error">{{ $message }}</div> @enderror
        </div>

        <div class="kns-row">
          <label class="kns-check">
            <input type="checkbox" id="remember-me" name="remember">
            <span>Ingat saya</span>
          </label>
        </div>

        <button class="kns-submit" type="submit">
          <i class="mdi mdi-login"></i> Masuk Sekarang
        </button>
      </form>

      <div class="kns-foot">
        <i class="mdi mdi-shield-lock-outline"></i> Akses khusus operator &amp; staf internal KNS NET
      </div>

    </div>
  </main>

</div>
@endsection
