<div class="card rounded-0 bg-6" data-card-height="150">
    <div class="card-top">
        <a href="#" class="close-menu float-end me-2 text-center mt-3 icon-40 notch-clear">
            <i class="fa fa-times color-white"></i>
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
        <i class="fa fa-home gradient-green color-white"></i>
        <span>Home</span>
        <i class="fa fa-angle-right"></i>
    </a>

    <a href="#">
        <i class="fa fa-user gradient-blue color-white"></i>
        <span>My Profile</span>
        <i class="fa fa-angle-right"></i>
    </a>

    <a href="#">
        <i class="fa fa-briefcase gradient-magenta color-white"></i>
        <span>Campaigns</span>
        <i class="fa fa-angle-right"></i>
    </a>

    <a href="#">
        <i class="fa fa-comments gradient-teal color-white"></i>
        <span>Messages</span>
        <i class="fa fa-angle-right"></i>
    </a>
</div>

<h6 class="menu-divider mt-4">Settings</h6>

<div class="list-group list-custom-small list-menu">
    <a href="#" data-menu="menu-colors">
        <i class="fa fa-brush gradient-highlight color-white"></i>
        <span>Theme</span>
        <i class="fa fa-angle-right"></i>
    </a>

    <a href="#" data-toggle-theme data-trigger-switch="switch-dark-mode">
        <i class="fa fa-moon gradient-dark color-white"></i>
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
                <i class="fa fa-sign-out-alt gradient-red color-white"></i>
                <span>Log Out</span>
                <i class="fa fa-angle-right"></i>
            </a>
        </form>
    </div>
@endauth

<h6 class="menu-divider font-10 mt-4">
    Made with <i class="fa fa-heart color-red-dark pl-1 pr-1"></i>
</h6>