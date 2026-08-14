<div class="card rounded-0 bg-6" data-card-height="150">
    <div class="card-top">
        <a href="#" class="close-menu float-end me-2 text-center mt-3 icon-40 notch-clear">
            <ion-icon name="close" class="color-white"></ion-icon>
        </a>
    </div>

    <div class="card-bottom">
        <h1 class="color-white ps-3 mb-n1 font-28">Influencer App</h1>
        <p class="mb-2 ps-3 font-12 color-white opacity-50">Welcome</p>
    </div>

    <div class="card-overlay bg-gradient"></div>
</div>

<div class="mt-4"></div>

<h6 class="menu-divider">Navigation</h6>

<div class="list-group list-custom-small list-menu">
    <a href="{{ url('/') }}">
        <ion-icon name="home-outline" class="gradient-green color-white"></ion-icon>
        <span>Home</span>
        <ion-icon name="chevron-forward-outline"></ion-icon>
    </a>

    <a href="#">
        <ion-icon name="person-outline" class="gradient-blue color-white"></ion-icon>
        <span>My Profile</span>
        <ion-icon name="chevron-forward-outline"></ion-icon>
    </a>

    <a href="#">
        <ion-icon name="briefcase-outline" class="gradient-magenta color-white"></ion-icon>
        <span>Campaigns</span>
        <ion-icon name="chevron-forward-outline"></ion-icon>
    </a>

    <a href="#">
        <ion-icon name="chatbubbles-outline" class="gradient-teal color-white"></ion-icon>
        <span>Messages</span>
        <ion-icon name="chevron-forward-outline"></ion-icon>
    </a>
</div>

<h6 class="menu-divider mt-4">Settings</h6>

<div class="list-group list-custom-small list-menu">
    <a href="#" data-menu="menu-colors">
        <ion-icon name="brush-outline" class="gradient-highlight color-white"></ion-icon>
        <span>Theme</span>
        <ion-icon name="chevron-forward-outline"></ion-icon>
    </a>

    <a href="#" data-toggle-theme data-trigger-switch="switch-dark-mode">
        <ion-icon name="moon-outline" class="gradient-dark color-white"></ion-icon>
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
               onclick="event.preventDefault(); this.closest('form').submit();">
                <ion-icon name="log-out-outline" class="gradient-red color-white"></ion-icon>
                <span>Log Out</span>
                <ion-icon name="chevron-forward-outline"></ion-icon>
            </a>
        </form>
    </div>
@endauth

<h6 class="menu-divider font-10 mt-4">
    Made with <ion-icon name="heart-outline" class="color-red-dark pl-1 pr-1"></ion-icon>
</h6>