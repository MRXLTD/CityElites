{{-- Visit completion sheet — role-conditional, only reachable once a
     visit is 'scheduled' AND its date has been reached
     (Visit::isVisitDateReached()). Influencer side: generates a fresh
     10-minute QR token + 4-digit PIN (VisitController::generateCode())
     and renders the QR client-side via the vendored qrcode-generator
     library — nothing is round-tripped through a server-rendered image.
     Brand side: a camera feed decoded live via the vendored jsQR library,
     plus the PIN as a manual fallback below the scan frame. Either path
     posts to VisitController::complete(), which validates server-side
     regardless of how the value got there. qrcode.js/jsQR.js themselves
     are loaded once from layouts/app.blade.php's own <head> (same as
     every other vendor script in this app) — NOT from here. A body
     `<script src>` inside a component this app include()s on three
     different pages gets recreated and reloaded by Turbo's own script-
     reactivation on every visit to any of them, and an external script
     loads asynchronously once (re)inserted — this file's own setup
     script below could run its `typeof qrcode === 'undefined'` guard
     before that reload had actually finished, silently no-op'ing
     window.openVisitCompleteSheet for the rest of that page visit.
     Loading them once in <head>, ahead of any page body, removes the
     race entirely. --}}

<div id="menu-visit-complete" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <p class="font-600 color-highlight mb-n1" id="visit-complete-context">&nbsp;</p>
        <h1 class="mb-3 font-20 color-theme" id="visit-complete-title">Complete Offer</h1>

        {{-- Influencer: show the code. --}}
        <div id="visit-complete-show-block" style="display:none;" class="text-center">
            <p class="font-11 opacity-70 mb-3">Show this to the brand on-site to confirm the visit.</p>

            <div class="mb-3">
                <img id="visit-complete-qr-img" src="" alt="QR code" style="width:200px; height:200px; margin:0 auto; display:block; border-radius:12px;">
            </div>

            <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Or share this PIN</p>
            <h1 class="font-32 mb-3" id="visit-complete-pin-display" style="letter-spacing:8px;">&mdash;</h1>

            <p class="font-11 opacity-60 mb-3" id="visit-complete-expiry"></p>

            <a href="#" id="visit-complete-refresh-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s" style="display:none;">Refresh Code</a>
        </div>

        {{-- Brand: scan or enter PIN. --}}
        <div id="visit-complete-scan-block" style="display:none;">
            <div class="mb-3" style="position:relative; border-radius:12px; overflow:hidden; background:#000;">
                <video id="visit-complete-video" playsinline muted style="width:100%; display:block;"></video>
                <div style="position:absolute; inset:0; border:3px solid rgba(255,255,255,0.5); border-radius:12px; pointer-events:none; margin:15%;"></div>
            </div>
            <canvas id="visit-complete-canvas" style="display:none;"></canvas>

            <p class="font-11 opacity-60 text-center mb-3" id="visit-complete-scan-status">Point the camera at the influencer's QR code.</p>

            <div class="divider mb-3"></div>

            <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Or Enter the 4-Digit PIN</p>
            <div class="input-style has-borders mb-3">
                <input type="text" id="visit-complete-pin-input" class="form-control" maxlength="4" inputmode="numeric" pattern="[0-9]*">
                <label>PIN</label>
            </div>
            <a href="#" id="visit-complete-pin-submit" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Confirm Completion</a>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const contextEl = document.getElementById('visit-complete-context');
    const showBlock = document.getElementById('visit-complete-show-block');
    const qrImg = document.getElementById('visit-complete-qr-img');
    const pinDisplay = document.getElementById('visit-complete-pin-display');
    const expiryEl = document.getElementById('visit-complete-expiry');
    const refreshBtn = document.getElementById('visit-complete-refresh-btn');

    const scanBlock = document.getElementById('visit-complete-scan-block');
    const video = document.getElementById('visit-complete-video');
    const canvas = document.getElementById('visit-complete-canvas');
    const scanStatus = document.getElementById('visit-complete-scan-status');
    const pinInput = document.getElementById('visit-complete-pin-input');
    const pinSubmit = document.getElementById('visit-complete-pin-submit');

    if (!showBlock || !scanBlock || !pinSubmit || typeof qrcode === 'undefined' || typeof jsQR === 'undefined') {
        return;
    }

    let activeVisitId = null;
    let activeRequiresContentApproval = false;
    let countdownTimer = null;
    let mediaStream = null;
    let scanning = false;
    let submitting = false;

    function openMenu() {
        const menu = document.getElementById('menu-visit-complete');
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) return;

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    function stopCamera() {
        scanning = false;

        if (mediaStream) {
            mediaStream.getTracks().forEach(function (track) { track.stop(); });
            mediaStream = null;
        }
    }

    function stopCountdown() {
        if (countdownTimer) {
            clearInterval(countdownTimer);
            countdownTimer = null;
        }
    }

    document.querySelector('#menu-visit-complete .close-menu').addEventListener('click', function () {
        stopCamera();
        stopCountdown();
    });

    function renderQr(token) {
        const qr = qrcode(0, 'M');
        qr.addData(token);
        qr.make();
        qrImg.src = qr.createDataURL(6, 8);
    }

    function startCountdown(expiresAtIso) {
        stopCountdown();

        function tick() {
            const remaining = Math.max(0, Math.floor((new Date(expiresAtIso).getTime() - Date.now()) / 1000));
            const minutes = Math.floor(remaining / 60);
            const seconds = remaining % 60;
            expiryEl.textContent = remaining > 0
                ? 'Refreshes in ' + minutes + ':' + (seconds < 10 ? '0' : '') + seconds
                : 'This code has expired.';

            if (remaining <= 0) {
                stopCountdown();
                refreshBtn.style.display = '';
            }
        }

        tick();
        countdownTimer = setInterval(tick, 1000);
    }

    function generateCode() {
        refreshBtn.style.display = 'none';

        fetch('/visits/' + activeVisitId + '/generate-code', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                if (result.status >= 200 && result.status < 300) {
                    renderQr(result.body.token);
                    pinDisplay.textContent = result.body.pin;
                    startCountdown(result.body.expires_at);
                    return;
                }

                AppToast.error(result.body.message || 'Could not generate a code. Please try again.');
            })
            .catch(function () {
                AppToast.error('Could not generate a code. Please try again.');
            });
    }

    function startScanning() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            scanStatus.textContent = 'Camera access is not available on this device — use the PIN below instead.';
            return;
        }

        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
            .then(function (stream) {
                mediaStream = stream;
                video.srcObject = stream;
                video.play();
                scanning = true;
                requestAnimationFrame(tick);
            })
            .catch(function () {
                scanStatus.textContent = 'Camera access was denied — use the PIN below instead.';
            });
    }

    function tick() {
        if (!scanning) return;

        const ctx = canvas.getContext('2d');

        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.height = video.videoHeight;
            canvas.width = video.videoWidth;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(imageData.data, imageData.width, imageData.height);

            if (code && code.data) {
                stopCamera();
                submitCompletion({ token: code.data });
                return;
            }
        }

        requestAnimationFrame(tick);
    }

    function submitCompletion(payload) {
        if (submitting) return;

        submitting = true;
        scanStatus.textContent = 'Confirming...';

        fetch('/visits/' + activeVisitId + '/complete', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify(payload),
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                submitting = false;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Visit completed!');
                    stopCamera();

                    // No explicit close of THIS sheet first — see
                    // application-detail-sheet.blade.php's identical
                    // comment for why (the target sheet's own openMenu()
                    // already deactivates whatever's currently open). An
                    // 'advertisement' offer goes to the content-approval
                    // sheet first (see visit-content-sheet.blade.php's own
                    // "once approved, falls through to rate" handoff); a
                    // 'review' offer skips straight to rating, unchanged.
                    if (activeRequiresContentApproval && typeof window.openVisitContentSheet === 'function') {
                        window.openVisitContentSheet(activeVisitId);
                        return;
                    }

                    if (typeof window.openVisitRateSheet === 'function') {
                        window.openVisitRateSheet(activeVisitId);
                        return;
                    }

                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                scanStatus.textContent = 'Point the camera at the influencer\'s QR code.';
                AppToast.error(result.body.message || 'That code did not work. Please try again.');
                startScanning();
            })
            .catch(function () {
                submitting = false;
                AppToast.error('Something went wrong. Please try again.');
                startScanning();
            });
    }

    window.openVisitCompleteSheet = function (visitId, prefetchedData) {
        activeVisitId = visitId;
        pinInput.value = '';

        function render(data) {
            contextEl.textContent = data.campaign_name + ' · ' + (data.is_brand ? data.influencer_name : data.business_name);
            activeRequiresContentApproval = !!data.requires_content_approval;

            if (data.is_brand) {
                showBlock.style.display = 'none';
                scanBlock.style.display = '';
                scanStatus.textContent = 'Point the camera at the influencer\'s QR code.';
                openMenu();
                startScanning();
            } else {
                scanBlock.style.display = 'none';
                showBlock.style.display = '';
                openMenu();
                generateCode();
            }
        }

        if (prefetchedData) {
            render(prefetchedData);
            return;
        }

        fetch('/visits/' + visitId, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(render)
            .catch(function () {
                AppToast.error('Could not load this visit. Please try again.');
            });
    };

    refreshBtn.addEventListener('click', function (event) {
        event.preventDefault();
        generateCode();
    });

    pinSubmit.addEventListener('click', function (event) {
        event.preventDefault();

        const pin = pinInput.value.trim();

        if (pin.length !== 4) {
            AppToast.error('Enter the 4-digit PIN.');
            return;
        }

        stopCamera();
        submitCompletion({ pin: pin });
    });

});
</script>
