{{-- Chat message chime — banner notifications (a popup for every
     notification type, theme-source's "Style 3" component-notifications-
     mobile.html pattern) were built and then scrapped by explicit
     request; only this chime survived. See app-notifications.js for the
     playback logic. --}}
<audio id="app-notification-chime-chat" preload="auto" src="{{ asset_v('gfx/sounds/chime-chat.mp3') }}"></audio>
