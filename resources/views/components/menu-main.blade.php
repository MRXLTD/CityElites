<div class="card rounded-0 {{ $sidebarImageUrl ?? null ? '' : 'bg-6' }}"
     data-card-height="150"
     @if($sidebarImageUrl ?? null) style="background-image:url('{{ $sidebarImageUrl }}'); background-size:cover; background-position:center;" @endif>
    <div class="card-top">
        <a href="#" class="close-menu float-end me-2 text-center mt-3 icon-40 notch-clear">
            <ion-icon name="close" class="color-white"></ion-icon>
        </a>
    </div>

    <div class="card-bottom">
        <h1 class="color-white ps-3 mb-n1 font-28">{{ $sidebarTitle }}</h1>
        <p class="mb-2 ps-3 font-12 color-white opacity-50">Welcome</p>
    </div>

    <div class="card-overlay bg-gradient"></div>
</div>

<div class="mt-4"></div>

<h6 class="menu-divider">Navigation</h6>

<div class="list-group list-custom-small list-menu">
    <a href="{{ auth()->check() ? route('dashboard') : url('/') }}">
        <ion-icon name="grid" class="gradient-green color-white"></ion-icon>
        <span>Dashboard</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    <a href="{{ auth()->check() ? route('profiles.show', auth()->user()->username) : '#' }}">
        <ion-icon name="person" class="gradient-blue color-white"></ion-icon>
        <span>My Profile</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    {{-- Brand-only — an influencer browses campaigns via Discover
         (its own footer-bar tab), not this sidebar. --}}
    @auth
        @if(auth()->user()->account_type === 'brand')
            <a href="{{ route('brand.campaigns.index') }}">
                <ion-icon name="briefcase" class="gradient-magenta color-white"></ion-icon>
                <span>Campaigns</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
        @endif
    @endauth

    <a href="{{ auth()->check() ? route('notifications.index') : '#' }}">
        <ion-icon name="notifications" class="gradient-orange color-white"></ion-icon>
        <span>Notifications</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>
</div>

<h6 class="menu-divider mt-4">Settings</h6>

<div class="list-group list-custom-small list-menu">
    <a href="{{ auth()->check() ? route('account.edit') : '#' }}">
        <ion-icon name="settings" class="gradient-blue color-white"></ion-icon>
        <span>Account Settings</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    <a href="{{ auth()->check() ? route('app-settings.edit') : '#' }}">
        <ion-icon name="construct" class="gradient-highlight color-white"></ion-icon>
        <span>App Settings</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>
</div>

@auth
    <div class="list-group list-custom-small list-menu mt-4">
        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <a href="#"
               id="logout-link"
               onclick="event.preventDefault(); this.closest('form').submit();">
                <ion-icon name="log-out" class="gradient-red color-white"></ion-icon>
                <span>Log Out</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
        </form>
    </div>
@endauth

<h6 class="menu-divider font-10 mt-4">
    Made with <ion-icon name="heart" class="color-red-dark pl-1 pr-1"></ion-icon>
</h6>