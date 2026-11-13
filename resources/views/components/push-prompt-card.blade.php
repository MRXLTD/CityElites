{{-- One-time "turn on push" prompt on both dashboards. Hidden by default;
     app-push.js shows it only when this device can enable push and the
     user hasn't decided yet (permission "default"), or — on an iPhone in
     a Safari tab — as an "Add to Home Screen" hint. "Not now" hides it
     for good on this device (localStorage); App Settings keeps the
     toggle either way. --}}
<div class="card card-style" id="push-prompt-card" style="display:none !important;">
    <div class="content mb-3">
        <div class="d-flex align-items-start">
            <span class="icon icon-m rounded-m gradient-blue color-white me-3 flex-shrink-0">
                <ion-icon name="notifications"></ion-icon>
            </span>
            <div class="flex-grow-1">
                <h4 class="mb-1">Never miss a reply</h4>

                <div data-push-mode="ask">
                    <p class="font-12 mb-2 line-height-s opacity-70">
                        Get notified about new messages, offers and visit dates, even when the app is closed.
                    </p>
                    <a href="#" class="btn btn-s rounded-xl bg-highlight color-white font-700 me-2" data-push-enable>Turn On</a>
                    <a href="#" class="btn btn-s rounded-xl bg-theme color-theme font-600 opacity-70" data-push-dismiss>Not Now</a>
                </div>

                <div data-push-mode="install">
                    <p class="font-12 mb-2 line-height-s opacity-70">
                        To get notifications on iPhone, tap Share
                        <ion-icon name="share" style="width:13px; height:13px;"></ion-icon>
                        → <strong>Add to Home Screen</strong>, then open the app from there.
                    </p>
                    <a href="#" class="btn btn-s rounded-xl bg-theme color-theme font-600 opacity-70" data-push-dismiss>Got It</a>
                </div>
            </div>
        </div>
    </div>
</div>
