{{-- Global Application Toasts --}}

<style>
    /*
     * AppKit's toast-tiny sizing is designed for very short 1-3 word
     * messages. Our messages are full sentences, so without an override
     * the text wraps across several lines while the pill-sized
     * border-radius stays huge relative to that tall box, producing a
     * rounded blob instead of a clean bar. Override shape/sizing here
     * rather than fighting the bundled theme CSS.
     */
    #toast-app-success.show,
    #toast-app-error.show,
    #toast-app-warning.show,
    #toast-app-info.show {
        display: flex !important;
        align-items: center;
        width: auto;
        max-width: min(92vw, 420px);
        min-width: 260px;
        border-radius: 14px;
        padding: 14px 20px;
        text-align: left;
        line-height: 1.35;
    }

    #toast-app-success ion-icon,
    #toast-app-error ion-icon,
    #toast-app-warning ion-icon,
    #toast-app-info ion-icon {
        flex-shrink: 0;
    }
</style>

<div id="toast-app-success"
     class="toast toast-tiny toast-top bg-green-dark"
     data-bs-delay="3500"
     data-bs-autohide="true">
    <ion-icon name="checkmark" class="me-3"></ion-icon>
    <span id="toast-app-success-message">Success</span>
</div>

<div id="toast-app-error"
     class="toast toast-tiny toast-top bg-red-dark"
     data-bs-delay="4000"
     data-bs-autohide="true">
    <ion-icon name="close" class="me-3"></ion-icon>
    <span id="toast-app-error-message">Something went wrong.</span>
</div>

<div id="toast-app-warning"
     class="toast toast-tiny toast-top bg-yellow-dark"
     data-bs-delay="4000"
     data-bs-autohide="true">
    <ion-icon name="warning-outline" class="me-3"></ion-icon>
    <span id="toast-app-warning-message">Please check the information.</span>
</div>

<div id="toast-app-info"
     class="toast toast-tiny toast-top bg-blue-dark"
     data-bs-delay="3500"
     data-bs-autohide="true">
    <ion-icon name="information-outline" class="me-3"></ion-icon>
    <span id="toast-app-info-message">Information</span>
</div>