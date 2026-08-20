{{-- In-app notification banner — theme-source/component-notifications-
     mobile.html's THIRD demo notification (class "notification
     notification-material", the sender-avatar/category/title/body
     pattern — explicit request: "Bootstrap Style 3"). Single reusable
     element, populated and shown via Bootstrap's own Toast JS component
     (same `bootstrap.Toast.getOrCreateInstance(el).show()` mechanism
     components/feedback.blade.php's AppToast already uses — the
     `data-bs-delay`/`data-bs-autohide` attributes in the theme-source
     markup are that same Bootstrap API, not vendor-wired on their own;
     `.notification.show`'s slide-down animation is this theme's own
     CSS, layered on top of the generic `.show` class Bootstrap's Toast
     JS toggles regardless of which visual component it's attached to).

     Real queuing (app-notifications.js) reuses this ONE element for
     every banner shown, one at a time — a proper multi-toast stack
     wasn't asked for and would be a lot of extra chrome for something
     that, by nature, rarely overlaps. --}}
<style>
    /*
     * Ionicons sizing gotcha (see CLAUDE.md's own checklist under Hard
     * UI/UX conventions) — vendor's .notification-icon i:first-child
     * rule is FontAwesome-shaped (font-size-driven), meaningless to an
     * <ion-icon>'s real SVG width/height. No close icon in this variant
     * (see the component's own docblock above) so the vendor rule's
     * i:last-child absolute-positioning half is simply unused here.
     */
    #app-notification .notification-icon ion-icon {
        width: 14px;
        height: 14px;
        margin: 0 5px 0 10px;
        vertical-align: -2px;
    }

    /* No avatar for this notification (counterpart has no uploaded
       profile picture) — reclaim the space img's own CSS normally
       reserves via p's padding-right. */
    #app-notification.no-avatar p {
        padding-right: 15px;
    }

    #app-notification {
        cursor: pointer;
    }
</style>

<div id="app-notification"
     class="notification notification-material bg-dark-dark"
     data-bs-delay="5000"
     data-bs-autohide="true">
    <span class="notification-icon">
        <ion-icon id="app-notification-icon" name="notifications"></ion-icon>
        <em id="app-notification-category" class="color-green1-light">Notification</em>
    </span>
    <img id="app-notification-avatar" src="" alt="">
    <h1 class="font-20 color-white" id="app-notification-title">&nbsp;</h1>
    <p class="pb-1 mt-n1" id="app-notification-body"></p>
</div>

<audio id="app-notification-chime-chat" preload="auto" src="{{ asset('gfx/sounds/chime-chat.mp3') }}"></audio>
<audio id="app-notification-chime-notification" preload="auto" src="{{ asset('gfx/sounds/chime-notification.mp3') }}"></audio>
