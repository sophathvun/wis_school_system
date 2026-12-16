@extends('layouts.app')
@section('title', 'My Profile')
@section('content')
    @php
        $profileUser = $profileUser ?? auth()->user();
        $profileLogoPath = $branding->report_logo_1_path ?? $branding->login_logo_path ?? $branding->sidebar_logo_path ?? null;
        $cardBackground = preg_match('/^#[0-9A-Fa-f]{6}$/', $profileUser->public_card_background ?? '')
            ? $profileUser->public_card_background
            : '#206bc4';
        $cardRgb = sscanf(ltrim($cardBackground, '#'), '%02x%02x%02x') ?: [32, 107, 196];
        $isLightCard = (($cardRgb[0] * 299) + ($cardRgb[1] * 587) + ($cardRgb[2] * 114)) > 180000;
        $shareTitle = trim(($profileUser->name ?: 'Staff Name Card') . ' - Western International School');
        $shareMessage = $shareTitle . ' ' . ($publicCardShareUrl ?? $publicCardUrl);
    @endphp
    <style>
        .profile-workspace{display:grid;grid-template-columns:250px minmax(0,1fr);gap:1rem;align-items:start}
        .profile-workspace-nav{position:sticky;top:1rem;display:flex;flex-direction:column;gap:.5rem;padding:.9rem;border:1px solid rgba(132,158,190,.25);border-radius:24px;background:radial-gradient(circle at 0 0,rgba(32,107,196,.1),transparent 45%),linear-gradient(180deg,#fff,#f7faff);box-shadow:0 18px 46px rgba(30,41,59,.1)}
        .profile-workspace-nav-heading{display:flex;align-items:center;gap:.7rem;padding:.65rem .55rem .9rem;margin-bottom:.35rem;border-bottom:1px solid #e5edf6}.profile-workspace-nav-heading>.avatar{display:grid;flex:0 0 42px;width:42px;height:42px;place-items:center;padding:0;line-height:1}.profile-workspace-nav-heading>.avatar .ti{display:block;line-height:1}
        .profile-workspace-nav-heading strong,.profile-workspace-nav-heading span{display:block}
        .profile-workspace-nav-heading strong{max-width:165px;overflow:hidden;color:#203a5f;text-overflow:ellipsis;white-space:nowrap}
        .profile-workspace-nav-heading span:last-child{margin-top:.15rem;color:#7b8da5;font-size:.78rem}
        .profile-workspace-tabs{display:flex;flex-direction:column;gap:.5rem}
        .profile-workspace-link{display:flex;align-items:center;gap:.75rem;width:100%;min-height:68px;padding:.7rem;border:1px solid transparent;border-radius:14px;background:transparent;color:#60758f;font:inherit;font-weight:700;text-align:left;cursor:pointer;transition:.18s ease}
        .profile-workspace-link:hover{background:#edf5ff;color:#206bc4}.profile-workspace-link>.ti-chevron-right{color:#8da0b8;font-size:1rem;transition:transform .18s ease,color .18s ease}.profile-workspace-link:hover>.ti-chevron-right,.profile-workspace-link.is-active>.ti-chevron-right{color:#206bc4;transform:translateX(2px)}
        .profile-workspace-link.is-active{border-color:rgba(32,107,196,.16);background:linear-gradient(135deg,#e8f2ff,#f4f9ff);color:#206bc4;box-shadow:0 10px 24px rgba(32,107,196,.12)}
        .profile-workspace-link-icon{display:grid;flex:0 0 42px;width:42px;height:42px;place-items:center;border-radius:14px;background:#e6f2ff;color:#206bc4;font-size:1.25rem}
        .profile-workspace-link-icon.is-purple{background:#f0eaff;color:#8b5cf6}
        .profile-workspace-link-copy{display:grid;min-width:0;gap:.1rem;text-align:left}
        .profile-workspace-link-copy strong{color:currentColor;font-size:.92rem}
        .profile-workspace-link-copy small{overflow:hidden;color:#8494aa;font-size:.72rem;font-weight:500;text-overflow:ellipsis;white-space:nowrap}
        .profile-workspace-content{min-width:0}.profile-workspace-panel[hidden]{display:none!important}.profile-workspace-panel:not([hidden]){animation:profile-panel-in .22s ease both}
        .profile-panel-card-header{display:flex;align-items:center;justify-content:space-between;gap:1rem}.profile-panel-header-icon{color:#206bc4;font-size:1.6rem}
        .profile-card-orientation-form{display:grid;gap:.35rem}.profile-card-orientation-form label{color:#60758f;font-size:.75rem;font-weight:700}.profile-qr-box{width:100%;min-height:300px;padding:1.5rem}.profile-qr-box img{width:min(300px,100%);height:auto}.profile-public-card-preview{height:auto!important;width:min(100%,520px);margin-inline:auto;min-height:0!important;overflow:hidden;padding:1rem 2rem 2rem!important;background:linear-gradient(145deg,color-mix(in srgb,var(--profile-card-background,#206bc4) 82%,#102e56),var(--profile-card-background,#206bc4)),radial-gradient(circle at 85% 10%,rgba(255,255,255,.2),transparent 28%)}.profile-public-card-brand{position:relative;z-index:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.15rem;margin-bottom:.25rem;color:#fff;font-size:.85rem;font-weight:800;text-align:center}.profile-public-card-brand img{width:190px;height:137px;object-fit:contain}.profile-public-card-mini-qr{position:static;width:max-content;margin-top:.75rem}.profile-public-card-portrait{aspect-ratio:54/90!important;width:min(100%,320px)}.profile-public-card-portrait .profile-public-card-top{flex-direction:column;align-items:flex-start}.profile-public-card-portrait .profile-public-card-photo{width:90px;height:112px;flex-basis:112px}.profile-public-card-light{color:#203a5f!important}.profile-public-card-light .profile-public-card-brand,.profile-public-card-light .profile-public-card-info p{color:rgba(32,58,95,.82)}.profile-public-card-light .profile-public-card-tags span,.profile-public-card-light .profile-public-card-details div{background:rgba(32,58,95,.1);color:#203a5f}
        .profile-public-card-preview{padding-top:4px!important}.profile-public-card-brand img{transform:translateY(-32px);margin-bottom:-32px}.profile-public-card-top{display:grid;grid-template-columns:30% minmax(0,1fr);gap:1.25rem}.profile-public-card-photo{width:100%;height:auto;aspect-ratio:3/4;grid-column:1;grid-row:1}.profile-public-card-info{grid-column:2;grid-row:1}.profile-public-card-info h3{font-size:1.3rem!important}.profile-public-card-portrait .profile-public-card-top{grid-template-columns:30% minmax(0,1fr)}
        .profile-public-card-info p{font-size:.85rem!important}.profile-public-card-info h3{text-transform:uppercase}.profile-public-card-tags{gap:3px!important;row-gap:3px!important;min-width:0;max-width:100%}.profile-public-card-tags span{justify-content:flex-start;align-items:flex-start;max-width:100%;min-width:0;padding:0!important;margin:0!important;line-height:1.15!important;background:transparent!important;color:#206bc4;overflow-wrap:anywhere;white-space:normal;word-break:break-word}.profile-public-card-tags span .ti,.profile-public-card-tags span i{flex:0 0 auto}.profile-public-card-mini-qr{position:static!important;grid-column:1 / -1;grid-row:2;display:flex;flex-direction:column;align-items:center;justify-content:center;width:100%;margin-top:2rem}.profile-public-card-mini-qr img{width:150px!important;height:150px!important;object-fit:contain}
        @keyframes profile-panel-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
        @media(max-width:767.98px){.profile-workspace{grid-template-columns:1fr}.profile-workspace-nav{position:static}.profile-workspace-tabs{display:grid;grid-template-columns:1fr}.profile-workspace-link{width:100%;min-height:62px;padding-inline:.7rem}.profile-workspace-link .ti-chevron-right{display:none}}
    </style>
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col">
                <h2>My Profile</h2>
                <div class="text-secondary">Manage your account and sign-in credentials.</div>
            </div>
            <div class="col-auto"><a class="btn btn-outline-primary" href="{{ route('help.index',['category'=>'profile']) }}"><i class="ti ti-book me-2" aria-hidden="true"></i>Help &amp; guides</a></div>
        </div>
    </div>
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" data-profile-validation-errors>
            <div class="fw-semibold">Your profile could not be saved. Please correct the following:</div>
            <ul class="mb-0 mt-2">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif
    @if (session('warning') || auth()->user()->must_change_password)
        <div class="alert alert-warning">{{ session('warning', 'Please change your temporary password before continuing.') }}
        </div>
    @endif
    <div class="profile-workspace" data-profile-workspace>
        <aside class="profile-workspace-nav" aria-label="Profile sections">
            <div class="profile-workspace-nav-heading">
                <span class="avatar avatar-md bg-blue-lt"><i class="ti ti-user"></i></span>
                <div class="profile-workspace-nav-title">
                    <strong>{{ $profileUser->name }}</strong>
                    <span>Personal workspace</span>
                </div>
                <button type="button" class="btn btn-icon btn-outline-primary profile-tabs-toggle" aria-expanded="true" title="Minimize profile tabs">
                    <i class="ti ti-layout-sidebar-left-collapse"></i>
                </button>
            </div>
            <div class="profile-workspace-tabs" role="tablist" aria-label="Profile sections">
            <button class="profile-workspace-link is-active" type="button" role="tab" aria-selected="true"
                aria-controls="profile-panel-profile-view" data-profile-panel="profile-view" data-profile-tab-label="My Profile">
                <span class="profile-workspace-link-icon"><i class="ti ti-user-circle"></i></span>
                <span class="profile-workspace-link-copy">
                    <strong>My Profile</strong>
                    <small>View personal information</small>
                </span>
                <i class="ti ti-chevron-right ms-auto"></i>
            </button>
            <button class="profile-workspace-link" type="button" role="tab" aria-selected="false"
                aria-controls="profile-panel-profile-edit" data-profile-panel="profile-edit" data-profile-tab-label="Edit Profile">
                <span class="profile-workspace-link-icon"><i class="ti ti-edit"></i></span>
                <span class="profile-workspace-link-copy">
                    <strong>Edit Profile</strong>
                    <small>Update account details</small>
                </span>
                <i class="ti ti-chevron-right ms-auto"></i>
            </button>
            <button class="profile-workspace-link" type="button" role="tab" aria-selected="false"
                aria-controls="profile-panel-name-card" data-profile-panel="name-card" data-profile-tab-label="My Name Card">
                <span class="profile-workspace-link-icon"><i class="ti ti-id-badge-2"></i></span>
                <span class="profile-workspace-link-copy">
                    <strong>My Name Card</strong>
                    <small>QR code and sharing</small>
                </span>
                <i class="ti ti-chevron-right ms-auto"></i>
            </button>
            <button class="profile-workspace-link" type="button" role="tab" aria-selected="false"
                aria-controls="profile-panel-preferences" data-profile-panel="preferences" data-profile-tab-label="Preferences">
                <span class="profile-workspace-link-icon is-green"><i class="ti ti-adjustments-horizontal"></i></span>
                <span class="profile-workspace-link-copy">
                    <strong>Preferences</strong>
                    <small>Theme and appearance</small>
                </span>
                <i class="ti ti-chevron-right ms-auto"></i>
            </button>
            @if ($canCustomizeDashboard ?? false)
                <a class="profile-workspace-link text-decoration-none" href="{{ route('dashboard.customize') }}" data-profile-tab-label="My Dashboard">
                    <span class="profile-workspace-link-icon is-purple"><i class="ti ti-layout-dashboard"></i></span>
                    <span class="profile-workspace-link-copy">
                        <strong>My Dashboard</strong>
                        <small>Customize dashboard widgets</small>
                    </span>
                    <i class="ti ti-chevron-right ms-auto"></i>
                </a>
            @endif
            </div>
        </aside>

        <main class="profile-workspace-content">
            <section id="profile-panel-name-card" class="profile-workspace-panel" role="tabpanel"
                data-profile-panel-content="name-card" hidden>
    <div class="card profile-name-card mb-3">
        <div class="card-header profile-name-card-header">
            <div>
                <div class="text-uppercase text-secondary fw-bold small">Public Name Card</div>
                <h3 class="card-title mb-0">My Name Card with QR</h3>
                <div class="text-secondary">Share your professional contact card. No username or password is shown.</div>
            </div>
            <span class="badge {{ $profileUser->public_card_enabled ? 'bg-success-lt' : 'bg-danger-lt' }}">
                {{ $profileUser->public_card_enabled ? 'Public Active' : 'Public Disabled' }}
            </span>
        </div>
        <div class="card-body">
            <div class="row g-4 align-items-stretch">
                <div class="col-lg-5">
                    <div class="profile-public-card-preview profile-public-card-{{ $profileUser->public_card_orientation ?: 'landscape' }} {{ $isLightCard ? 'profile-public-card-light' : '' }}"
                        style="--profile-card-background: {{ $cardBackground }}; background: linear-gradient(145deg, {{ $cardBackground }}, {{ $cardBackground }}) !important">
                        <div class="profile-public-card-brand">
                            @if ($profileLogoPath)
                                <img src="{{ asset('storage/' . $profileLogoPath) }}" alt="School Logo 1">
                            @endif
                        </div>
                        <div class="profile-public-card-top" style="display: grid; grid-template-columns: 30% minmax(0, 1fr);">
                            <div class="profile-public-card-photo" style="grid-column: 1; grid-row: 1; width: 100%; height: auto; aspect-ratio: 3 / 4;">
                                @if ($profileUser->photo_path)
                                    <img src="{{ asset('storage/' . $profileUser->photo_path) }}" alt="{{ $profileUser->name }}">
                                @else
                                    <span>{{ mb_substr($profileUser->name ?: 'S', 0, 1) }}</span>
                                @endif
                            </div>
                            <div class="profile-public-card-info" style="grid-column: 2; grid-row: 1;">
                                <h3>{{ $profileUser->name }}</h3>
                                <p>{{ $profileUser->position?->name ?: 'Staff / Teacher' }}</p>
                                <div class="profile-public-card-tags"><span><i class="ti ti-phone"></i>{{ $profileUser->phone ?: '—' }}</span><span><i class="ti ti-mail"></i>{{ $profileUser->email ?: '—' }}</span></div>
                            </div>
                        </div>
                        <div class="profile-public-card-mini-qr">
                            <img src="{{ $publicCardQrUrl }}" alt="Name card QR">
                            <span>Scan</span>
                        </div>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="profile-qr-panel">
                        <div class="profile-qr-box">
                            <img src="{{ $publicCardQrUrl }}" alt="Public name card QR code">
                        </div>
                        <div class="profile-qr-meta">
                            <div>
                                <strong>{{ number_format((int) $profileUser->public_card_scan_count) }}</strong>
                                <span>Scans</span>
                            </div>
                            <div>
                                <strong>{{ $profileUser->public_card_last_viewed_at?->format('d-M-Y') ?: '—' }}</strong>
                                <span>Last viewed</span>
                            </div>
                        </div>
                        <div class="profile-card-link-box">
                            <input class="form-control" value="{{ $publicCardUrl }}" readonly id="publicCardUrl">
                            <button class="btn btn-outline-primary" type="button" id="copyPublicCardUrl">
                                <i class="ti ti-copy"></i>
                            </button>
                        </div>
                        <div class="profile-share-actions">
                            <a class="btn btn-outline-primary" href="{{ $publicCardUrl }}" target="_blank" rel="noopener">
                                <i class="ti ti-eye"></i> View
                            </a>
                            <a class="btn btn-outline-success" href="{{ $publicCardVcardUrl }}">
                                <i class="ti ti-address-book"></i> Save Contact
                            </a>
                            <a class="btn btn-outline-secondary profile-name-card-print-button" href="{{ $publicCardUrl }}?print=1"
                                title="Print name card" aria-label="Print name card" id="profileNameCardPrintButton"
                                data-print-url="{{ $publicCardUrl }}?print=1">
                                <i class="ti ti-printer"></i>
                            </a>
                            <a class="btn btn-outline-info" target="_blank" rel="noopener"
                                href="https://t.me/share/url?url={{ urlencode($publicCardShareUrl ?? $publicCardUrl) }}&text={{ urlencode($shareTitle) }}">
                                <i class="ti ti-brand-telegram"></i>
                            </a>
                            <a class="btn btn-outline-success" target="_blank" rel="noopener"
                                href="https://wa.me/?text={{ urlencode($shareMessage) }}">
                                <i class="ti ti-brand-whatsapp"></i>
                            </a>
                            <a class="btn btn-outline-primary" target="_blank" rel="noopener"
                                href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($publicCardShareUrl ?? $publicCardUrl) }}" title="Share on Facebook Messenger" aria-label="Share on Facebook Messenger">
                                <i class="ti ti-brand-messenger"></i>
                            </a>
                        </div>
                        <div class="profile-card-settings">
                            <form method="POST" action="{{ route('profile.name-card.update') }}" class="profile-card-orientation-form">
                                @csrf
                                @method('PATCH')
                                <label for="publicCardOrientation">Card orientation</label>
                                <select class="form-select" id="publicCardOrientation" name="public_card_orientation" data-profile-auto-submit>
                                    <option value="landscape" @selected(($profileUser->public_card_orientation ?: 'landscape') === 'landscape')>Landscape</option>
                                    <option value="portrait" @selected(($profileUser->public_card_orientation ?: 'landscape') === 'portrait')>Portrait</option>
                                </select>
                                <label for="publicCardBackground">Background color</label>
                                <input class="form-control form-control-color" type="color" id="publicCardBackground"
                                    name="public_card_background" value="{{ $profileUser->public_card_background ?: '#206bc4' }}"
                                    title="Choose name-card background color" data-profile-auto-submit>
                            </form>
                            <form method="POST" action="{{ route('profile.name-card.update') }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="public_card_enabled" value="0">
                                <label class="profile-card-toggle">
                                    <input type="checkbox" name="public_card_enabled" value="1"
                                        @checked($profileUser->public_card_enabled) data-profile-auto-submit>
                                    <span></span>
                                    <strong>Allow public QR card</strong>
                                </label>
                            </form>
                            <form method="POST" action="{{ route('profile.name-card.regenerate') }}"
                                id="regenerateNameCardForm">
                                @csrf
                                <button class="btn btn-outline-danger w-100" type="submit">
                                    <i class="ti ti-refresh"></i> Regenerate QR
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
            </section>

            <section id="profile-panel-preferences" class="profile-workspace-panel" role="tabpanel"
                data-profile-panel-content="preferences" hidden>
                <div class="card profile-preferences-card">
                    <div class="card-header profile-panel-card-header">
                        <div>
                            <div class="text-uppercase text-secondary fw-bold small">Personal Preferences</div>
                            <h3 class="card-title mb-0">Theme Settings</h3>
                            <div class="text-secondary">Customize the appearance for your account.</div>
                        </div>
                        <i class="ti ti-palette profile-panel-header-icon"></i>
                    </div>
                    <div class="card-body profile-theme-settings">
                        @include('layouts.partials.setting', ['embedded' => true])
                    </div>
                </div>
            </section>

            <section id="profile-panel-profile-view" class="profile-workspace-panel" role="tabpanel"
                data-profile-panel-content="profile-view" hidden>
                <div class="card profile-readonly-card">
                    <div class="card-header profile-panel-card-header">
                        <div>
                            <div class="text-uppercase text-secondary fw-bold small">Staff Profile</div>
                            <h3 class="card-title mb-0">My Profile</h3>
                            <div class="text-secondary">Personal information</div>
                        </div>
                        <i class="ti ti-eye profile-panel-header-icon"></i>
                    </div>
                    <div class="card-body">
                        <div class="profile-readonly-hero">
                            <div class="profile-readonly-avatar">
                                @if ($profileUser->photo_path)
                                    <img src="{{ asset('storage/' . $profileUser->photo_path) }}" alt="{{ $profileUser->name }}">
                                @else
                                    <span>{{ mb_substr($profileUser->name ?: 'S', 0, 1) }}</span>
                                @endif
                            </div>
                            <div>
                                <h4>{{ $profileUser->name ?: '—' }}</h4>
                                <p>{{ $profileUser->position?->name ?: 'Staff / Teacher' }}</p>
                            </div>
                        </div>
                        <div class="profile-readonly-columns">
                            <div class="profile-readonly-column">
                                <div class="profile-readonly-row"><span>Staff ID</span><strong>{{ $profileUser->staff_id ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Staff Name</span><strong>{{ $profileUser->name ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Gender</span><strong>{{ $profileUser->gender ? ucfirst(strtolower($profileUser->gender)) : '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Date of Birth</span><strong>{{ $profileUser->date_of_birth?->format('d-M-Y') ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Phone</span><strong>{{ $profileUser->phone ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Email</span><strong>{{ $profileUser->email ?: '—' }}</strong></div>
                            </div>
                            <div class="profile-readonly-column">
                                <div class="profile-readonly-row"><span>Position</span><strong>{{ $profileUser->position?->name ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Department</span><strong>{{ $profileUser->department?->hierarchy_name ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Campus Assign</span><strong>{{ $profileUser->campuses->pluck('campus_name_en')->filter()->join(', ') ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Username</span><strong>{{ $profileUser->username ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Role</span><strong>{{ $profileUser->roles->pluck('name')->filter()->join(', ') ?: '—' }}</strong></div>
                                <div class="profile-readonly-row"><span>Account Status</span><strong>{{ $profileUser->status ? 'Active' : 'Inactive' }}</strong></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="profile-panel-profile-edit" class="profile-workspace-panel" role="tabpanel"
                data-profile-panel-content="profile-edit" hidden>
    <div class="card">
        <div class="card-header profile-panel-card-header">
            <div>
                <div class="text-uppercase text-secondary fw-bold small">Account Settings</div>
                <h3 class="card-title mb-0">Edit Profile</h3>
                <div class="text-secondary">Update your account details</div>
            </div>
            <i class="ti ti-user-circle profile-panel-header-icon"></i>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">@csrf
                <div class="profile-edit-photo mb-4"><label class="form-label">Profile Photo</label>
                    <div class="logo-dropzone profile-photo-dropzone" id="profilePhotoDropzone" tabindex="0">
                        <div class="profile-photo-dropzone-copy">
                            <i class="ti ti-cloud-upload logo-dropzone-icon"></i>
                            <div><strong>Drag and drop profile photo here</strong></div>
                            <div class="text-secondary">or click, paste, or upload a file</div>
                        </div>
                        <div id="profilePhotoPreview" class="profile-photo-preview-wrap @if (!auth()->user()->photo_path) d-none @endif"><img
                                src="{{ auth()->user()->photo_path ? asset('storage/' . auth()->user()->photo_path) : '#' }}"
                                alt="Profile photo preview"
                                class="profile-photo-preview-image">
                        </div><input class="profile-photo-file-input" type="file" name="photo" id="profile_photo"
                            accept="image/jpeg,image/png,image/webp" aria-label="Choose profile photo">
                    </div><small class="form-hint">JPG, PNG, or WEBP. Maximum size: 10 MB. Square photo, saved as WebP up to 40 KB. Click Use Photo in the editor, then Save changes below.</small>
                    @error('photo')<div class="text-danger mt-2" role="alert">{{ $message }}</div>@enderror
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2 d-none" id="profilePhotoEdit"><i class="ti ti-photo-edit me-1"></i>Edit Photo</button>
                </div>
                <div class="row g-3 profile-edit-layout">
                    <div class="col-lg-8 profile-edit-staff-column">
                        <div class="card profile-edit-info-card h-100">
                            <div class="card-header profile-edit-section-header">STAFF INFORMATION</div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Staff ID</label><input class="form-control"
                                            value="{{ $profileUser->staff_id ?: '—' }}" readonly></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Staff Name</label><input class="form-control"
                                            name="name" value="{{ old('name', $profileUser->name) }}" required></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Gender</label><select class="form-select" name="gender">
                                            <option value="">Select Gender</option>
                                            <option value="Male" @selected(strtolower((string) old('gender', $profileUser->gender)) === 'male')>Male</option>
                                            <option value="Female" @selected(strtolower((string) old('gender', $profileUser->gender)) === 'female')>Female</option>
                                            <option value="Other" @selected(strtolower((string) old('gender', $profileUser->gender)) === 'other')>Other</option>
                                        </select></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Date of Birth</label><input class="form-control"
                                            type="date" name="date_of_birth" value="{{ old('date_of_birth', $profileUser->date_of_birth?->format('Y-m-d')) }}"></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Position</label><input class="form-control"
                                            value="{{ $profileUser->position?->name ?: '—' }}" readonly></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Department</label><input class="form-control"
                                            value="{{ $profileUser->department?->hierarchy_name ?: '—' }}" readonly></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Phone Number</label><input class="form-control"
                                            type="tel" name="phone" value="{{ old('phone', $profileUser->phone) }}"></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Email</label><input class="form-control" type="email"
                                            name="email" value="{{ old('email', $profileUser->email) }}" required></div>
                                    <div class="col-md-6 premium-form-field"><label class="form-label">Role</label><input class="form-control"
                                            value="{{ $profileUser->roles->pluck('name')->filter()->join(', ') ?: '—' }}" readonly></div>
                                    <div class="col-md-6 premium-form-field profile-select-arrow-field"><label class="form-label">Login Method</label><select class="form-select" name="login_identifier">
                                            <option value="username" @selected(old('login_identifier', $profileUser->login_identifier ?: 'username') === 'username')>Username only</option>
                                            <option value="email" @selected(old('login_identifier', $profileUser->login_identifier) === 'email')>Email only</option>
                                            <option value="both" @selected(old('login_identifier', $profileUser->login_identifier) === 'both')>Username or Email</option>
                                        </select></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4 profile-edit-logon-column">
                        <div class="card profile-edit-info-card h-100">
                            <div class="card-header profile-edit-section-header">LOGON INFORMATION</div>
                            <div class="card-body">
                                <div class="row g-3">

                                    <div class="col-12 premium-form-field"><label class="form-label">Username</label><input class="form-control"
                                            name="username" value="{{ old('username', $profileUser->username) }}" required></div>
                                    <div class="col-12 premium-form-field"><label class="form-label">New Password</label><input class="form-control"
                                            type="password" name="password" minlength="8" placeholder=" "><small class="text-secondary">Leave blank to keep
                                            the current password.</small></div>
                                    <div class="col-12 premium-form-field"><label class="form-label">Confirm Password</label><input class="form-control"
                                            type="password" name="password_confirmation" minlength="8" placeholder=" "></div>
                                </div>
                                <div class="profile-passkey-panel mt-4" data-passkey-settings
                                    data-options-url="{{ route('profile.passkeys.options') }}"
                                    data-store-url="{{ route('profile.passkeys.store') }}">
                                    <div class="profile-passkey-heading">
                                        <div>
                                            <strong><i class="ti ti-scan-face me-1" aria-hidden="true"></i>Face or Passkey Login</strong>
                                            <small>Use Windows Hello, Face ID, Android biometrics, a device PIN, or a security key.</small>
                                        </div>
                                        <span class="badge bg-primary-lt" data-passkey-count>{{ $profileUser->webauthnCredentials->count() }}</span>
                                    </div>
                                    <div class="profile-passkey-enroll">
                                        <label for="passkeyDeviceName">Device name</label>
                                        <input class="form-control" id="passkeyDeviceName" type="text" maxlength="120"
                                            value="My device" autocomplete="off">
                                        <label for="passkeyCurrentPassword">Current password</label>
                                        <input class="form-control" id="passkeyCurrentPassword" type="password"
                                            autocomplete="current-password">
                                        <button class="btn btn-outline-primary" type="button" id="addProfilePasskey">
                                            <i class="ti ti-plus me-1" aria-hidden="true"></i>Add Face or Passkey
                                        </button>
                                    </div>
                                    <div class="profile-passkey-status" id="profilePasskeyStatus" role="status" aria-live="polite"></div>
                                    <div class="profile-passkey-list" id="profilePasskeyList">
                                        @forelse ($profileUser->webauthnCredentials->sortByDesc('created_at') as $passkey)
                                            <div class="profile-passkey-item" data-passkey-item>
                                                <i class="ti ti-key" aria-hidden="true"></i>
                                                <div>
                                                    <strong>{{ $passkey->name }}</strong>
                                                    <small>Added {{ $passkey->created_at?->format('d-M-Y H:i') }}@if ($passkey->last_used_at) · Last used {{ $passkey->last_used_at->format('d-M-Y H:i') }}@endif</small>
                                                </div>
                                                <button class="btn btn-sm btn-outline-danger" type="button" data-remove-passkey
                                                    data-delete-url="{{ route('profile.passkeys.destroy', $passkey) }}"
                                                    aria-label="Remove {{ $passkey->name }}" title="Remove passkey">
                                                    <i class="ti ti-trash" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        @empty
                                            <div class="profile-passkey-empty" data-passkey-empty>No face or passkey login is registered yet.</div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div><button class="btn btn-primary mt-4">Save changes</button>
            </form>
        </div>
    </div>
            </section>

        </main>
    </div>
    @include('photos._editor', ['editorId' => 'profilePhotoCropModal', 'photoTitle' => 'Profile Photo Studio', 'photoWidth' => 400, 'photoHeight' => 400, 'backgroundUrl' => route('profile.photo.background', [], false)])
    @vite('resources/js/profilePhoto.js')
    @vite('resources/js/profile.js')
    @vite('resources/css/pages/profile.css')
@endsection
