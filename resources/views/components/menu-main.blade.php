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
    <a href="{{ url('/') }}">
        <ion-icon name="home" class="gradient-green color-white"></ion-icon>
        <span>Home</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    <a href="{{ auth()->check() ? route('profiles.show', auth()->user()->username) : '#' }}">
        <ion-icon name="person" class="gradient-blue color-white"></ion-icon>
        <span>My Profile</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    <a href="{{ auth()->check() && auth()->user()->account_type === 'brand'
        ? route('brand.campaigns.index')
        : (auth()->check() && auth()->user()->account_type === 'influencer' ? route('campaigns.discover') : '#') }}">
        <ion-icon name="briefcase" class="gradient-magenta color-white"></ion-icon>
        <span>Campaigns</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    <a href="{{ auth()->check() ? route('chats.index') : '#' }}">
        <ion-icon name="chatbubbles" class="gradient-teal color-white"></ion-icon>
        <span>Chats</span>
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

    <a href="#" data-menu="menu-colors">
        <ion-icon name="brush" class="gradient-highlight color-white"></ion-icon>
        <span>Theme</span>
        <ion-icon name="chevron-forward"></ion-icon>
    </a>

    <a href="#" data-toggle-theme data-trigger-switch="switch-dark-mode">
        <ion-icon name="moon" class="gradient-dark color-white"></ion-icon>
        <span>Dark Mode</span>

        <div class="custom-control small-switch ios-switch">
            <input
                data-toggle-theme
                type="checkbox"
                class="ios-input"
                id="toggle-dark-menu"
            >
            <label class="custom-control-label" for="toggle-dark-menu"></label>
        </div>
    </a>
</div>

@auth
    <h6 class="menu-divider mt-4">Account</h6>

    <div class="list-group list-custom-small list-menu">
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