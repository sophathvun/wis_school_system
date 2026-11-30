<div class="navbar-nav flex-row d-lg-none mobile-navbar-actions">
    <div class="nav-item">
        <a href="{{ request()->fullUrlWithQuery(['theme' => 'dark']) }}" class="nav-link hide-theme-dark" title="Enable dark mode" aria-label="Enable dark mode"><i class="ti ti-moon icon" aria-hidden="true"></i></a>
        <a href="{{ request()->fullUrlWithQuery(['theme' => 'light']) }}" class="nav-link hide-theme-light" title="Enable light mode" aria-label="Enable light mode"><i class="ti ti-sun icon" aria-hidden="true"></i></a>
    </div>
    <div class="nav-item dropdown mobile-navbar-notifications">
        <a href="#" class="nav-link position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Show notifications" data-navbar-notification-toggle>
            <i class="ti ti-bell icon" aria-hidden="true"></i>
            <span class="navbar-notification-badge {{ ($headerUnreadNotifications ?? 0) ? '' : 'd-none' }}" data-navbar-notification-badge>{{ $headerUnreadNotifications ?? 0 }}</span>
        </a>
        @include('layouts.partials.notification-menu', ['mobile' => true])
    </div>
    <div class="nav-item">
        <a href="{{ route('chat.index') }}" class="nav-link position-relative" aria-label="Open chat" title="Chat" data-navbar-chat-link>
            <i class="ti ti-messages icon" aria-hidden="true"></i><span class="navbar-notification-badge navbar-chat-badge d-none" data-navbar-chat-badge>0</span>
        </a>
    </div>
    @auth
        <div class="nav-item dropdown">
            <a href="#" class="nav-link" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Open profile menu">
                <span class="avatar avatar-sm" @if(auth()->user()->photo_path) style="background-image: url('{{ asset('storage/'.auth()->user()->photo_path) }}')" @endif>
                    @unless(auth()->user()->photo_path){{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name,0,1)) }}@endunless
                </span>
            </a>
            @include('layouts.partials.profile-menu', ['mobile' => true])
        </div>
    @endauth
</div>
