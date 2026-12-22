@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    @php($branding = \App\Models\BrandingSetting::current())
    @php($isChristmas = now('Asia/Phnom_Penh')->month === 12)


    <div class="auth-flip-page{{ $isChristmas ? ' auth-christmas' : '' }}">
        @if($isChristmas)<div class="auth-christmas-snow" aria-hidden="true"></div>@endif
        <button class="auth-theme-toggle" type="button" id="authThemeToggle" aria-label="Switch theme" title="Switch theme"><i
                class="ti ti-moon" aria-hidden="true"></i><span>Night mode</span></button>
        <div class="auth-flip-card is-username" id="authFlipCard">
            <section class="auth-panel auth-form-panel">
                <div class="auth-form-content">
                    @php($loginLogo = $branding->login_logo_path ?: $branding->favicon_path)
                    @if ($loginLogo)
                        <div class="auth-brand-logo"><img src="{{ asset('storage/' . $loginLogo) }}" alt="School logo"></div>
                    @endif
                    @if($isChristmas)<div class="auth-season-greeting"><img src="{{ asset('images/auth/merry-christmas-gold-inline.webp') }}" alt="Merry Christmas" width="880" height="293" decoding="async"></div>@endif
                    <h1 id="authTitle">Username Login</h1>
                    <p id="authSubtitle">Sign in with your school system username.</p>
                    @if (session('success'))
                        <div class="alert alert-success" role="status"><i
                                class="ti ti-circle-check me-1"></i>{{ session('success') }}</div>
                    @endif
                    @if (session('error') || $errors->any())
                        <div class="alert alert-danger d-flex align-items-start gap-2" role="alert" aria-live="assertive">
                            <i class="ti ti-alert-circle mt-1"></i><span>
                                @if (session('error')){{ session('error') }}
                                @else
                                    <ul class="mb-0 ps-3">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </span></div>
                    @endif
                    <form method="POST" action="/login" id="authLoginForm"
                        data-login-mode="{{ old('login_by', 'username') === 'email' ? 'email' : 'username' }}">
                        @csrf
                        <input type="hidden" name="login_by" id="loginBy" value="username">
                        <input type="hidden" name="identifier" id="loginIdentifier">
                        <div class="mb-3" id="usernameInputGroup">
                            <label class="form-label" for="usernameIdentifier">Username</label>
                            <div class="auth-input-wrap"><i class="ti ti-user" aria-hidden="true"></i><input
                                    class="form-control" id="usernameIdentifier" type="text"
                                    value="{{ old('login_by') === 'username' ? old('identifier') : '' }}"
                                    autocomplete="username" autocapitalize="none" spellcheck="false"></div>
                        </div>
                        <div class="mb-3" id="emailInputGroup">
                            <label class="form-label" for="emailIdentifier">Email address</label>
                            <div class="auth-input-wrap"><i class="ti ti-mail" aria-hidden="true"></i><input
                                    class="form-control" id="emailIdentifier" type="email" data-email-enhance="off"
                                    value="{{ old('login_by') === 'email' ? old('identifier') : '' }}"
                                    autocomplete="username" autocapitalize="none" spellcheck="false">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="authPassword">Password</label>
                            <div class="auth-input-wrap"><i class="ti ti-lock" aria-hidden="true"></i><input
                                    class="form-control auth-password" id="authPassword" type="password" name="password"
                                    required autocomplete="current-password"><button class="auth-password-toggle"
                                    type="button" id="togglePassword" aria-label="Show password" title="Show password"><i
                                        class="ti ti-eye"></i></button></div>
                        </div>
                        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="remember"><span
                                class="form-check-label">Remember me</span></label>
                        <button class="auth-submit" type="submit">Sign in</button>
                        <div class="auth-passkey-separator"><span>or</span></div>
                        <button class="auth-passkey-button" type="button" id="passkeyLogin"
                            data-options-url="{{ route('passkeys.login.options') }}"
                            data-login-url="{{ route('passkeys.login') }}">
                            <i class="ti ti-scan-face" aria-hidden="true"></i>
                            <span>Sign in with Face or Passkey</span>
                        </button>
                        <div class="auth-passkey-status" id="passkeyLoginStatus" role="status" aria-live="polite"></div>
                        <div class="auth-mode-note"><a href="{{ route('password.request') }}">Forgot password?</a></div>
                    </form>
                </div>
            </section>
            <section class="auth-panel auth-switch-panel">
                <div class="auth-switch-content">
                    @if($isChristmas)
                    <div class="auth-christmas-art" aria-hidden="true">
                        <svg class="auth-santa" viewBox="0 0 150 190" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <ellipse cx="77" cy="180" rx="45" ry="6" fill="#071F19" fill-opacity=".3"/>
                            <g class="auth-santa-body">
                                <path d="M47 139l-2 30h24l5-27m6 0 4 27h24l-6-30" fill="#B92F45"/>
                                <path d="M44 164h26v12H36c-5-7 1-11 8-12zm39 0h25c8 1 13 5 8 12H83z" fill="#172C2B"/>
                                <path d="M45 88c-13 5-23 20-25 35l16 5 13-21" fill="#D74652"/>
                                <path d="M22 119l16 5-4 11-16-5z" fill="#FFF4E5"/>
                                <ellipse cx="22" cy="136" rx="10" ry="11" fill="#D74652"/>
                                <g class="auth-santa-wave">
                                    <path d="M100 92c15-4 22-16 22-31l15 2c2 24-9 41-28 49" fill="#D74652"/>
                                    <path d="M119 58l20 2-1 12-20-2z" fill="#FFF4E5"/>
                                    <path d="M121 59c-5-7-6-13-1-16l6 5c-3-14 0-24 7-23 8 1 11 17 5 32z" fill="#D74652"/>
                                </g>
                                <path d="M49 88c13-7 39-7 52 0l14 62H35z" fill="#D74652"/>
                                <path d="M70 94h12v51H70z" fill="#FFF4E5"/>
                                <path d="M38 126h73l3 13H35z" fill="#172C2B"/>
                                <rect x="66" y="125" width="23" height="16" rx="3" fill="#EAC677"/>
                                <rect x="72" y="129" width="11" height="8" rx="1" fill="#172C2B"/>
                                <path d="M35 145h80v11H35z" fill="#FFF4E5"/>
                                <ellipse cx="76" cy="64" rx="30" ry="31" fill="#F3C5AA"/>
                                <path d="M46 65c-2 28 13 42 30 44 20-7 32-22 29-45-7 12-17 18-29 18S52 77 46 65z" fill="#FFF4E5"/>
                                <path d="M75 78c-9-9-18-6-21 1 8 7 15 5 21-1zm1 0c9-9 18-6 21 1-8 7-15 5-21-1z" fill="white"/>
                                <ellipse cx="76" cy="73" rx="7" ry="5" fill="#E8A38F"/>
                                <path d="M61 62q4-5 8 0m16 0q4-5 8 0" stroke="#34413A" stroke-width="2.5" stroke-linecap="round"/>
                                <path d="M71 87q5 5 10 0" stroke="#B76060" stroke-width="2" stroke-linecap="round"/>
                                <path d="M48 48c1-27 19-40 38-35 16 4 25 17 32 25l-10 10c-5-8-11-12-15-13l8 15" fill="#D74652"/>
                                <rect x="44" y="43" width="62" height="14" rx="7" fill="#FFF4E5"/>
                                <circle cx="118" cy="42" r="10" fill="#FFF4E5"/>
                            </g>
                        </svg>
                        <svg viewBox="0 0 280 235" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <ellipse cx="140" cy="218" rx="100" ry="10" fill="white" fill-opacity=".12"/>
                            <path d="M140 13l5 11 12 1-9 8 3 12-11-6-11 6 3-12-9-8 12-1z" fill="#F3D394"/>
                            <path d="M140 41L92 106h21l-42 51h27l-42 49h168l-42-49h27l-42-51h21z" fill="#2A7961"/>
                            <path d="M140 41l48 65h-21l42 51h-27l42 49h-84z" fill="#3C9274"/>
                            <path d="M115 91c15 9 33 13 52 12M95 142c31 15 61 18 91 10M77 189c45 14 88 17 126 9" stroke="#F3D394" stroke-width="3" stroke-linecap="round"/>
                            <g fill="#F3D394"><circle cx="127" cy="74" r="4"/><circle cx="158" cy="123" r="4"/><circle cx="116" cy="165" r="4"/><circle cx="172" cy="183" r="4"/></g>
                            <g fill="#DA6470"><circle cx="147" cy="91" r="5"/><circle cx="118" cy="127" r="5"/><circle cx="167" cy="157" r="5"/><circle cx="97" cy="186" r="5"/></g>
                            <path d="M131 207h18v13h-18z" fill="#C89D65"/>
                            <rect x="47" y="190" width="38" height="29" rx="3" fill="#AE3B50"/><path d="M62 190h7v29" fill="#F3D394"/>
                            <path d="M66 190c-23-19-18-26-9-21 7 4 9 21 9 21zm0 0c22-18 18-25 9-20-7 4-9 20-9 20z" stroke="#F3D394" stroke-width="3"/>
                            <rect x="198" y="201" width="34" height="19" rx="3" fill="#E5C68B"/><path d="M211 201h7v19" fill="#AE3B50"/>
                            <g fill="white" fill-opacity=".7"><circle cx="63" cy="62" r="2"/><circle cx="204" cy="70" r="2"/><circle cx="46" cy="132" r="2"/><circle cx="225" cy="142" r="2"/><circle cx="97" cy="40" r="1.5"/><circle cx="187" cy="31" r="1.5"/></g>
                            <path d="M211 103v10m-5-5h10M76 93v8m-4-4h8" stroke="#F3D394" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                        <p class="auth-christmas-wish">A season of joy &amp; learning</p>
                    </div>
                    @endif
                    <i class="ti ti-arrows-left-right"></i>
                    <h2 id="switchTitle">Use email instead?</h2>
                    <p id="switchText">Flip the form and sign in with your email address.</p>
                    <button class="auth-switch-button" type="button" id="switchAuthMode">Email Login <i
                            class="ti ti-arrow-right ms-1"></i></button>
                </div>
            </section>
        </div>
    </div>

    @vite('resources/js/authLogin.js')
    @vite('resources/css/pages/auth-login.css')
@endsection
