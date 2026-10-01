@extends('layouts.app')

@section('title', $otherPartyName)

@section('content')

{{-- Own inline flex wrapper rather than changing .page-title itself —
     every other page using that class just has a plain <h1>, and this is
     the only one that also needs a small avatar beside it. Falls back to
     a themed icon badge when the other party hasn't uploaded a photo
     ($otherPartyImageUrl — see ChatController::show()). --}}
<div class="page-title page-title-fixed page-title-pinned">
    <div class="d-flex align-items-center">
        <div class="rounded-circle overflow-hidden gradient-highlight d-flex align-items-center justify-content-center me-2" style="width:36px; height:36px; flex-shrink:0;">
            @if($otherPartyImageUrl)
                <img src="{{ $otherPartyImageUrl }}" style="width:100%; height:100%; object-fit:cover;">
            @else
                <ion-icon name="{{ auth()->user()->account_type === 'brand' ? 'person' : 'briefcase' }}" class="color-white" style="width:18px; height:18px;"></ion-icon>
            @endif
        </div>
        <h1 class="mb-0">{{ $otherPartyName }}</h1>
    </div>
</div>

<div class="page-title-clear"></div>

{{-- theme-source/page-chat.html's speech-bubble pattern. Vendor's own
     .speech-left/.speech-right class names are the OPPOSITE of what
     they sound like — see the big comment on .speech-bubble.speech-right
     in app-theme.css before touching this pairing. OUTGOING (the
     current viewer's own messages) get .speech-left + bg-highlight, so
     they render on the RIGHT, accent-coloured, per explicit request
     ("outgoing chat bubbles in the user's selected theme colour").
     INCOMING (the other party's) get .speech-right + color-theme, so
     they render on the LEFT, theme-aware neutral. --}}
<div class="content mt-0" id="chat-messages">
    <p class="text-center mb-3" id="chat-load-older-wrap" style="{{ $hasOlderMessages ? '' : 'display:none;' }}">
        <a href="#" id="chat-load-older-btn" class="btn btn-s rounded-s border-highlight color-highlight font-700">
            Show older messages
        </a>
    </p>

    <div id="chat-messages-list">
        @include('chat.messages-list')
    </div>
</div>

<div class="chat-composer-clear"></div>

{{-- Anti-spam gate (see Conversation::canUserSendMessage()) — both the
     real composer and this locked strip always exist in the DOM (one
     just starts hidden), so poll()'s live can_send toggle (below) is a
     plain show/hide rather than needing to inject/remove the composer's
     own markup a second time in JS. --}}
<div class="chat-composer-bar" id="chat-composer-bar" style="{{ $canSendMessage ? '' : 'display:none;' }}">
    <a href="#" id="chat-attach-btn" class="chat-composer-attach bg-gray-dark color-white">
        <ion-icon name="add"></ion-icon>
    </a>
    <input type="text" id="chat-message-input" placeholder="Enter your message here" maxlength="2000">
    <a href="#" id="chat-send-btn" class="chat-composer-send gradient-highlight color-white">
        <ion-icon name="paper-plane"></ion-icon>
    </a>
</div>

<div class="chat-composer-bar text-center opacity-70 font-11" id="chat-composer-locked" style="{{ $canSendMessage ? 'display:none;' : '' }}">
    <ion-icon name="lock-closed-outline" class="me-2" style="width:16px; height:16px; flex-shrink:0;"></ion-icon>
    <span id="chat-composer-locked-reason">{{ $lockReason }}</span>
</div>

{{-- theme-source/page-chat.html's #menu-upload sheet — File/Photo/
     Camera/Location (Video wasn't asked for). Each visible row triggers
     a hidden native file input (or geolocation, for Location) rather
     than navigating anywhere itself. --}}
<div id="menu-chat-upload" class="menu menu-box-bottom rounded-m" data-menu-height="290" data-menu-effect="menu-over">
    <div class="content">
        <div class="list-group list-custom-small ps-2 me-2 mb-3">
            <a href="#" id="chat-upload-file-trigger">
                <ion-icon name="document-text" class="gradient-blue color-white"></ion-icon>
                <span>File</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
            <a href="#" id="chat-upload-photo-trigger">
                <ion-icon name="image" class="gradient-green color-white"></ion-icon>
                <span>Photo</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
            <a href="#" id="chat-upload-camera-trigger">
                <ion-icon name="camera" class="gradient-magenta color-white"></ion-icon>
                <span>Camera</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
            <a href="#" id="chat-upload-location-trigger">
                <ion-icon name="location" class="gradient-teal color-white"></ion-icon>
                <span>Location</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
        </div>
    </div>
</div>

{{-- Tap an own, still-editable/unsendable bubble to open this — same
     row-list pattern as #menu-chat-upload above. Edit/Unsend rows are
     shown/hidden per-tap by the JS below, based on the tapped bubble's
     own data-can-edit/data-can-unsend attributes. --}}
<div id="menu-chat-message-actions" class="menu menu-box-bottom rounded-m" data-menu-height="235" data-menu-effect="menu-over">
    <div class="content">
        <div class="list-group list-custom-small ps-2 me-2 mb-3">
            <a href="#" id="chat-message-edit-trigger">
                <ion-icon name="create" class="gradient-blue color-white"></ion-icon>
                <span>Edit Message</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
            <a href="#" id="chat-message-unsend-trigger">
                <ion-icon name="trash" class="gradient-red color-white"></ion-icon>
                <span>Unsend Message</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
        </div>
    </div>
</div>

<input type="file" id="chat-file-input" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv" style="display:none;">
<input type="file" id="chat-photo-input" accept="image/*" style="display:none;">
<input type="file" id="chat-camera-input" accept="image/*" capture="environment" style="display:none;">

{{-- theme-source/component-action-modals.html's #menu-maps pattern
     (embedded map iframe + menu-title + a primary action button),
     adapted to OpenStreetMap instead of Google Maps. One shared modal
     for every location bubble on the page — populated with that
     bubble's own lat/lng right before it's opened (see the
     chat-attachment-location delegated click handler below), since a
     single static #menu-* element can't hold per-message content. --}}
<div id="menu-chat-location" class="menu menu-box-modal rounded-m" data-menu-height="380" data-menu-width="350">
    <div class="responsive-iframe max-iframe">
        <iframe id="chat-location-frame" src="" frameborder="0"></iframe>
    </div>
    <div class="menu-title">
        <p class="color-highlight">Shared</p>
        <h1>Location</h1>
        <a href="#" class="close-menu"><ion-icon name="close-circle"></ion-icon></a>
    </div>
    <div class="content mt-n2">
        <a href="#" id="chat-location-open-link" target="_blank" rel="noopener" class="btn btn-full btn-m shadow-l rounded-s text-uppercase font-600 gradient-teal color-white mt-n2">Open in OpenStreetMap</a>
    </div>
</div>

{{-- Same shared-modal approach as above, for tapping a photo bubble —
     no ready-made theme-source pattern for an image viewer, so this is
     a minimal custom modal: the image itself plus a download action. --}}
<div id="menu-chat-image" class="menu menu-box-modal rounded-m" data-menu-height="420" data-menu-width="350">
    <div class="menu-title">
        <p class="color-highlight">Shared</p>
        <h1>Photo</h1>
        <a href="#" class="close-menu"><ion-icon name="close-circle"></ion-icon></a>
    </div>
    <div class="content mt-n2">
        <img id="chat-image-preview" src="" alt="Photo" class="rounded-s w-100 mb-3">
        <a href="#" id="chat-image-download-link" download class="btn btn-full btn-m shadow-l rounded-s text-uppercase font-600 gradient-blue color-white">Download</a>
    </div>
</div>

{{-- A visit_proposed/visit_scheduled/visit_reschedule_requested/
     visit_reschedule_declined/visit_cancelled/visit_completed event card
     in this thread is tappable (see messages-list.blade.php) — these
     three sheets are what it opens, via the shared
     window.openVisitSheetForId() router (defined in visit-schedule-
     sheet.blade.php), same instances the Applications pages already use. --}}
@include('components.visit-schedule-sheet')
@include('components.visit-complete-sheet')
@include('components.visit-content-sheet')
@include('components.visit-rate-sheet')

{{-- An offer_accepted event card is ALSO tappable — opens the same
     application/offer detail sheet the Applications/Offers list pages
     use (role-conditional: a viewer is always exactly one of the two
     account types), via window.openApplicationSheetForId() below. Both
     are self-contained "fetch on open" sheets with no dependency on
     anything from their usual host page. --}}
@auth
    @if(auth()->user()->account_type === 'brand')
        @include('components.application-detail-sheet')
    @elseif(auth()->user()->account_type === 'influencer')
        @include('components.offer-detail-sheet')
    @endif
@endauth

<script>
document.addEventListener('DOMContentLoaded', function () {

    const messagesEl = document.getElementById('chat-messages');
    const inputEl = document.getElementById('chat-message-input');
    const sendBtn = document.getElementById('chat-send-btn');
    const composerBarEl = document.getElementById('chat-composer-bar');
    const composerLockedEl = document.getElementById('chat-composer-locked');
    const composerLockedReasonEl = document.getElementById('chat-composer-locked-reason');

    // This page's own inline script can be reached by a stale Turbo
    // redispatch landing on a DIFFERENT page (see CLAUDE.md's Turbo Drive
    // gotchas) — bail out rather than assume these elements exist.
    if (!messagesEl || !inputEl || !sendBtn || !composerBarEl || !composerLockedEl || !composerLockedReasonEl) {
        return;
    }

    // Toggles the composer vs. the locked strip live from poll()'s
    // can_send/lock_reason (see below) — both elements always exist in
    // the DOM (server-rendered per ChatController::show()'s own
    // canSendMessage/lockReason), this just flips which is visible.
    function applyCanSend(canSend, lockReason) {
        composerBarEl.style.display = canSend ? '' : 'none';
        composerLockedEl.style.display = canSend ? 'none' : '';

        if (!canSend && lockReason) {
            composerLockedReasonEl.textContent = lockReason;
        }
    }

    const conversationId = {{ $conversation->id }};

    let lastMessageId = {{ $messages->last()?->id ?? 0 }};
    // Seeds poll()'s edit/unsend/read sync cursor — see poll() below and
    // ChatController::show()'s own comment on why this comes from the
    // SERVER's clock, not the browser's.
    let lastSyncAt = '{{ $serverTime }}';
    let sending = false;
    let editingMessageId = null;

    // ---- "Show older messages" ----

    const loadOlderWrap = document.getElementById('chat-load-older-wrap');
    const loadOlderBtn = document.getElementById('chat-load-older-btn');
    const messagesListEl = document.getElementById('chat-messages-list');
    let loadingOlder = false;

    if (loadOlderBtn && messagesListEl) {
        loadOlderBtn.addEventListener('click', function (event) {

            event.preventDefault();

            if (loadingOlder) {
                return;
            }

            const oldestBubble = messagesListEl.querySelector('[data-message-id]');
            const beforeId = oldestBubble ? oldestBubble.dataset.messageId : '0';

            loadingOlder = true;
            loadOlderBtn.classList.add('btn-disabled');

            fetch('/chats/' + conversationId + '/messages/older?before_id=' + beforeId, {
                headers: { 'Accept': 'text/html' },
            })
                .then(function (response) {
                    return response.text();
                })
                .then(function (html) {

                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = html;

                    const marker = wrapper.firstElementChild;

                    // Prepending content above the reader's current
                    // scroll position would otherwise yank the page
                    // (the browser keeps scrollTop fixed relative to the
                    // document top, not to whatever the reader was
                    // actually looking at) — recording the scroll
                    // height before insertion and adding back exactly
                    // how much the page just grew keeps the same
                    // messages under the reader's eye instead.
                    const previousHeight = document.body.scrollHeight;
                    const previousScroll = window.scrollY;

                    while (marker.firstChild) {
                        messagesListEl.insertBefore(marker.firstChild, messagesListEl.firstChild);
                    }

                    window.scrollTo(0, previousScroll + (document.body.scrollHeight - previousHeight));

                    loadOlderWrap.style.display = marker.dataset.hasOlder === '1' ? '' : 'none';
                })
                .catch(function () {
                    AppToast.error('Could not load older messages. Please try again.');
                })
                .finally(function () {
                    loadingOlder = false;
                    loadOlderBtn.classList.remove('btn-disabled');
                });
        });
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value ?? '';
        return div.innerHTML;
    }

    function formatFileSize(bytes) {
        if (!bytes) {
            return '';
        }

        if (bytes < 1024 * 1024) {
            return Math.round(bytes / 1024) + ' KB';
        }

        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    // Mirrors the bubble shapes chat/show.blade.php's own Blade loop
    // renders for the initial page load — kept in sync by hand (no
    // shared template mechanism between Blade and JS exists anywhere in
    // this app), so a change to one needs the same change in the other.
    function appendBubble(message, isOwn) {
        if (message.event_type) {
            appendEventCard(message);
            return;
        }

        const bubbleClass = 'speech-bubble ' + (isOwn ? 'speech-left bg-highlight color-white' : 'speech-right color-theme');
        const bubble = document.createElement('div');
        bubble.dataset.messageId = message.id;

        // A message just appended here was either just sent by ME (POST/
        // attach response) or just arrived from the other party via
        // poll() — either way it's brand new, always inside the 15-
        // minute edit/unsend window, so these can be set unconditionally
        // rather than needing the server to also echo eligibility flags.
        if (isOwn) {
            bubble.dataset.canEdit = message.attachment_type ? '0' : '1';
            bubble.dataset.canUnsend = '1';

            if (!message.attachment_type) {
                bubble.dataset.body = message.body || '';
            }
        }

        if (message.attachment_type === 'photo') {
            bubble.className = bubbleClass + ' speach-image';
            const tap = document.createElement('a');
            tap.href = '#';
            tap.className = 'chat-image-tap';
            tap.dataset.url = message.attachment_url;
            const img = document.createElement('img');
            img.src = message.attachment_url;
            img.alt = 'Photo';
            img.loading = 'lazy';
            tap.appendChild(img);
            bubble.appendChild(tap);
        } else if (message.attachment_type === 'file') {
            bubble.className = bubbleClass;
            const link = document.createElement('a');
            link.href = message.attachment_url;
            link.download = message.attachment_name;
            link.className = 'chat-attachment-file';
            link.innerHTML = '<ion-icon name="document-text"></ion-icon>'
                + '<span class="chat-attachment-file-name">' + escapeHtml(message.attachment_name)
                + (message.attachment_size ? ' <span class="opacity-60">(' + formatFileSize(message.attachment_size) + ')</span>' : '')
                + '</span>';
            bubble.appendChild(link);
        } else if (message.attachment_type === 'location') {
            bubble.className = bubbleClass;
            const link = document.createElement('a');
            link.href = '#';
            link.className = 'chat-attachment-location';
            link.dataset.lat = message.attachment_lat;
            link.dataset.lng = message.attachment_lng;
            link.innerHTML = '<ion-icon name="location"></ion-icon><span>Open to view</span>';
            bubble.appendChild(link);
        } else {
            bubble.className = bubbleClass;
            bubble.innerHTML = escapeHtml(message.body)
                + (message.edited ? ' <span class="chat-edited-tag opacity-60">(edited)</span>' : '');
        }

        const time = document.createElement('p');
        time.className = 'font-10 opacity-50 mb-0 ' + (isOwn ? 'text-end' : 'text-start');
        time.appendChild(document.createTextNode(message.time_label));

        if (isOwn) {
            const statusIcon = document.createElement('ion-icon');
            statusIcon.setAttribute('name', message.read ? 'checkmark-done-outline' : 'checkmark-outline');
            statusIcon.className = 'chat-status-icon' + (message.read ? ' chat-status-read' : '');
            statusIcon.dataset.statusFor = message.id;
            time.appendChild(document.createTextNode(' '));
            time.appendChild(statusIcon);
        }

        const clear = document.createElement('div');
        clear.className = 'clearfix';

        messagesEl.appendChild(bubble);
        messagesEl.appendChild(time);
        messagesEl.appendChild(clear);

        window.scrollTo(0, document.body.scrollHeight);

        if (message.id > lastMessageId) {
            lastMessageId = message.id;
        }
    }

    // Mirrors the Blade loop's own event-card branch (isEventCard()) —
    // same reasoning as appendBubble() above.
    function appendEventCard(message) {
        const clearBefore = document.createElement('div');
        clearBefore.className = 'clearfix';

        const card = document.createElement('div');
        card.className = 'card card-style chat-event-card' + (message.is_clickable_event_card ? ' chat-event-card-clickable' : '');
        card.dataset.messageId = message.id;
        if (message.is_clickable_event_card) {
            // visit_id is null for an offer_accepted card (nothing's been
            // proposed yet) — only set the attribute when there's a real
            // value, since a stringified "null" dataset value would still
            // be truthy when the click delegation below checks for it.
            if (message.visit_id) {
                card.dataset.visitId = message.visit_id;
            }
            if (message.application_id) {
                card.dataset.applicationId = message.application_id;
            }
            card.setAttribute('role', 'button');
        }
        // Same accent-vs-neutral pill as messages-list.blade.php's own
        // Blade rendering of $message->eventAction() — see that file's
        // comment for why (mirrors influencer/offers.blade.php's
        // "Complete Offer"/"Scheduled" badge language).
        let actionHtml = '';
        if (message.event_action) {
            const pillClass = message.event_action.primary ? 'color-white bg-highlight' : 'bg-theme color-theme';
            actionHtml = '<span class="badge rounded-s font-10 font-600 ms-auto text-nowrap d-inline-flex align-items-center ' + pillClass + '">'
                + escapeHtml(message.event_action.label)
                + '<ion-icon name="chevron-forward" class="ms-1" style="width:12px; height:12px;"></ion-icon></span>';
        }

        card.innerHTML = '<div class="content d-flex align-items-center">'
            + '<span class="icon icon-m rounded-m ' + (message.event_gradient_class || 'gradient-blue') + ' scale-box me-3">'
            + '<ion-icon name="' + (message.event_icon || 'megaphone') + '"></ion-icon></span>'
            + '<div><h4 class="mb-0">' + escapeHtml(message.event_title) + '</h4>'
            + (message.event_subtitle ? '<p class="mb-0 opacity-60 font-11">' + escapeHtml(message.event_subtitle) + '</p>' : '')
            + (message.event_note ? '<p class="mb-0 opacity-70 font-11 mt-1 fst-italic">&ldquo;' + escapeHtml(message.event_note) + '&rdquo;</p>' : '')
            + '</div>'
            + actionHtml
            + '</div>';

        const time = document.createElement('p');
        time.className = 'font-10 opacity-50 mb-0 text-center';
        time.textContent = message.time_label;

        const clearAfter = document.createElement('div');
        clearAfter.className = 'clearfix';

        messagesEl.appendChild(clearBefore);
        messagesEl.appendChild(card);
        messagesEl.appendChild(time);
        messagesEl.appendChild(clearAfter);

        window.scrollTo(0, document.body.scrollHeight);

        if (message.id > lastMessageId) {
            lastMessageId = message.id;
        }
    }

    // Live-updates an already-rendered bubble after a successful edit —
    // used both for MY OWN edit (immediate, from the PATCH response) and
    // for the OTHER party's edit arriving via poll()'s updated_messages.
    function patchBubble(message) {
        const bubble = document.querySelector('.speech-bubble[data-message-id="' + message.id + '"]');

        if (!bubble || message.attachment_type || message.event_type) {
            return;
        }

        bubble.innerHTML = escapeHtml(message.body)
            + (message.edited ? ' <span class="chat-edited-tag opacity-60">(edited)</span>' : '');
        bubble.dataset.body = message.body || '';
    }

    // Removes a bubble entirely after an unsend — its own timestamp line
    // and clearfix are always the next two DOM siblings (see how every
    // bubble is appended above), never separate lookups.
    function removeMessageBubble(id) {
        const bubble = document.querySelector('[data-message-id="' + id + '"]');

        if (!bubble) {
            return;
        }

        const time = bubble.nextElementSibling;
        const clear = time ? time.nextElementSibling : null;

        bubble.remove();
        if (time) { time.remove(); }
        if (clear) { clear.remove(); }
    }

    function applyReadUpTo(readUpTo) {
        document.querySelectorAll('.chat-status-icon').forEach(function (icon) {
            const id = parseInt(icon.dataset.statusFor, 10);

            if (id && id <= readUpTo && icon.getAttribute('name') !== 'checkmark-done-outline') {
                icon.setAttribute('name', 'checkmark-done-outline');
                icon.classList.add('chat-status-read');
            }
        });
    }

    // ============================================================
    // EDIT-MODE COMPOSER — repurposes the existing attach (+) and
    // send buttons rather than adding new DOM: while editing, + becomes
    // a cancel-edit (x) and the paper-plane becomes a checkmark. Keeps
    // .chat-composer-bar's height fixed (it's position:fixed with a
    // hand-tuned .chat-composer-clear spacer to match — see app-theme
    // .css — so growing it for a second "editing" row would throw that
    // off).
    // ============================================================

    function enterEditMode(id, body) {
        editingMessageId = String(id);
        inputEl.value = body || '';
        inputEl.placeholder = 'Edit your message…';
        inputEl.focus();

        const sendIcon = sendBtn.querySelector('ion-icon');
        if (sendIcon) { sendIcon.setAttribute('name', 'checkmark'); }

        const attachIcon = attachBtn ? attachBtn.querySelector('ion-icon') : null;
        if (attachIcon) { attachIcon.setAttribute('name', 'close'); }
    }

    function exitEditMode() {
        editingMessageId = null;
        inputEl.value = '';
        inputEl.placeholder = 'Enter your message here';

        const sendIcon = sendBtn.querySelector('ion-icon');
        if (sendIcon) { sendIcon.setAttribute('name', 'paper-plane'); }

        const attachIcon = attachBtn ? attachBtn.querySelector('ion-icon') : null;
        if (attachIcon) { attachIcon.setAttribute('name', 'add'); }
    }

    function sendMessage() {
        const body = inputEl.value.trim();

        if (!body || sending) {
            return;
        }

        sending = true;

        const isEdit = editingMessageId !== null;
        const url = isEdit
            ? '/chats/' + conversationId + '/messages/' + editingMessageId
            : '/chats/' + conversationId + '/messages';

        fetch(url, {
            method: isEdit ? 'PATCH' : 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ body: body }),
        })
            .then(function (response) {
                if (!response.ok) {
                    return response.json().then(function (data) {
                        throw new Error(data.message || 'Request failed');
                    });
                }
                return response.json();
            })
            .then(function (message) {
                inputEl.value = '';

                if (isEdit) {
                    patchBubble(message);
                    exitEditMode();
                } else {
                    appendBubble(message, true);
                }
            })
            .catch(function (error) {
                AppToast.error(error.message || (isEdit ? 'Could not save your edit. Please try again.' : 'Could not send your message. Please try again.'));
            })
            .finally(function () {
                sending = false;
            });
    }

    sendBtn.addEventListener('click', function (event) {
        event.preventDefault();
        sendMessage();
    });

    inputEl.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            sendMessage();
        }

        if (event.key === 'Escape' && editingMessageId) {
            exitEditMode();
        }
    });

    // ============================================================
    // ATTACHMENTS — File, Photo, Camera, Location
    // ============================================================

    const attachBtn = document.getElementById('chat-attach-btn');
    const fileInput = document.getElementById('chat-file-input');
    const photoInput = document.getElementById('chat-photo-input');
    const cameraInput = document.getElementById('chat-camera-input');
    const fileTrigger = document.getElementById('chat-upload-file-trigger');
    const photoTrigger = document.getElementById('chat-upload-photo-trigger');
    const cameraTrigger = document.getElementById('chat-upload-camera-trigger');
    const locationTrigger = document.getElementById('chat-upload-location-trigger');

    let uploading = false;

    function closeUploadSheet() {
        const menu = document.getElementById('menu-chat-upload');
        const hider = document.querySelector('.menu-hider');

        if (menu) { menu.classList.remove('menu-active'); }
        if (hider) { hider.classList.remove('menu-active'); }
    }

    function uploadAttachment(formData) {
        if (uploading) {
            return;
        }

        uploading = true;

        fetch('/chats/' + conversationId + '/attachments', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: formData,
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {
                if (result.status >= 200 && result.status < 300) {
                    appendBubble(result.body, true);
                    return;
                }

                const firstError = result.body.errors ? Object.values(result.body.errors)[0][0] : null;
                AppToast.error(firstError || result.body.message || 'Could not send that. Please try again.');
            })
            .catch(function () {
                AppToast.error('Could not send that. Please try again.');
            })
            .finally(function () {
                uploading = false;
            });
    }

    function uploadFile(file, type) {
        const formData = new FormData();
        formData.append('type', type);
        formData.append('attachment', file);
        uploadAttachment(formData);
    }

    if (attachBtn) {
        attachBtn.addEventListener('click', function (event) {
            event.preventDefault();

            if (editingMessageId) {
                exitEditMode();
                return;
            }

            const menu = document.getElementById('menu-chat-upload');
            const hider = document.querySelector('.menu-hider');

            if (!menu || !hider) {
                return;
            }

            document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
            menu.classList.add('menu-active');
            hider.classList.add('menu-active');
        });
    }

    if (fileTrigger && fileInput) {
        fileTrigger.addEventListener('click', function (event) {
            event.preventDefault();
            closeUploadSheet();
            fileInput.click();
        });

        fileInput.addEventListener('change', function () {
            if (this.files[0]) {
                uploadFile(this.files[0], 'file');
            }
            this.value = '';
        });
    }

    if (photoTrigger && photoInput) {
        photoTrigger.addEventListener('click', function (event) {
            event.preventDefault();
            closeUploadSheet();
            photoInput.click();
        });

        photoInput.addEventListener('change', function () {
            if (this.files[0]) {
                uploadFile(this.files[0], 'photo');
            }
            this.value = '';
        });
    }

    if (cameraTrigger && cameraInput) {
        cameraTrigger.addEventListener('click', function (event) {
            event.preventDefault();
            closeUploadSheet();
            cameraInput.click();
        });

        cameraInput.addEventListener('change', function () {
            if (this.files[0]) {
                uploadFile(this.files[0], 'photo');
            }
            this.value = '';
        });
    }

    if (locationTrigger) {
        locationTrigger.addEventListener('click', function (event) {
            event.preventDefault();
            closeUploadSheet();

            if (!navigator.geolocation) {
                AppToast.error('Location isn’t available on this device.');
                return;
            }

            AppToast.warning('Getting your location…');

            navigator.geolocation.getCurrentPosition(
                function (position) {
                    const formData = new FormData();
                    formData.append('type', 'location');
                    formData.append('lat', position.coords.latitude);
                    formData.append('lng', position.coords.longitude);
                    uploadAttachment(formData);
                },
                function () {
                    AppToast.error('Could not get your location. Please check your device permissions.');
                }
            );
        });
    }

    // ============================================================
    // ATTACHMENT VIEWERS + MESSAGE ACTIONS — one delegated listener on
    // messagesEl for every tap-driven interaction inside the thread,
    // since bubbles/cards are added dynamically by appendBubble() above
    // (same reasoning as every other delegated handler in this app).
    // Location/photo taps open their own viewer modal (theme-source/
    // component-action-modals.html's #menu-maps pattern, adapted to
    // OpenStreetMap for location; a custom minimal viewer for photo).
    // A tap that lands on an own, still-manageable bubble but NOT on
    // one of those inner links opens the Edit/Unsend sheet instead.
    // ============================================================

    function openModal(menu) {
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) {
            return;
        }

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    let actionTargetId = null;
    let actionTargetBody = '';

    const editTrigger = document.getElementById('chat-message-edit-trigger');
    const unsendTrigger = document.getElementById('chat-message-unsend-trigger');

    function closeMessageActionsSheet() {
        const menu = document.getElementById('menu-chat-message-actions');
        const hider = document.querySelector('.menu-hider');

        if (menu) { menu.classList.remove('menu-active'); }
        if (hider) { hider.classList.remove('menu-active'); }
    }

    // Tries the brand sheet's own open function, then the influencer
    // one — only one of the two is ever included on this page (see the
    // role-conditional include block above), so this needs no explicit
    // role check of its own.
    window.openApplicationSheetForId = function (applicationId) {
        if (typeof window.openApplicationDetail === 'function') {
            window.openApplicationDetail(applicationId);
        } else if (typeof window.openOfferDetail === 'function') {
            window.openOfferDetail(applicationId);
        }
    };

    messagesEl.addEventListener('click', function (event) {
        const eventCard = event.target.closest('.chat-event-card-clickable');

        if (eventCard) {
            event.preventDefault();

            if (eventCard.dataset.visitId && typeof window.openVisitSheetForId === 'function') {
                window.openVisitSheetForId(eventCard.dataset.visitId);
            } else if (eventCard.dataset.applicationId) {
                window.openApplicationSheetForId(eventCard.dataset.applicationId);
            }

            return;
        }

        const locationLink = event.target.closest('.chat-attachment-location');

        if (locationLink) {
            event.preventDefault();

            const lat = locationLink.dataset.lat;
            const lng = locationLink.dataset.lng;
            const delta = 0.005;
            const bbox = (parseFloat(lng) - delta) + ',' + (parseFloat(lat) - delta) + ','
                + (parseFloat(lng) + delta) + ',' + (parseFloat(lat) + delta);

            document.getElementById('chat-location-frame').src =
                'https://www.openstreetmap.org/export/embed.html?bbox=' + bbox + '&marker=' + lat + ',' + lng;
            document.getElementById('chat-location-open-link').href =
                'https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lng + '#map=16/' + lat + '/' + lng;

            openModal(document.getElementById('menu-chat-location'));
            return;
        }

        const imageLink = event.target.closest('.chat-image-tap');

        if (imageLink) {
            event.preventDefault();

            const url = imageLink.dataset.url;
            document.getElementById('chat-image-preview').src = url;
            document.getElementById('chat-image-download-link').href = url;

            openModal(document.getElementById('menu-chat-image'));
            return;
        }

        const bubble = event.target.closest('.speech-bubble[data-can-edit], .speech-bubble[data-can-unsend]');

        if (!bubble) {
            return;
        }

        const canEdit = bubble.dataset.canEdit === '1';
        const canUnsend = bubble.dataset.canUnsend === '1';

        if (!canEdit && !canUnsend) {
            return;
        }

        actionTargetId = bubble.dataset.messageId;
        actionTargetBody = bubble.dataset.body || '';

        if (editTrigger) { editTrigger.style.display = canEdit ? '' : 'none'; }
        if (unsendTrigger) { unsendTrigger.style.display = canUnsend ? '' : 'none'; }

        openModal(document.getElementById('menu-chat-message-actions'));
    });

    function unsendMessage(id) {
        fetch('/chats/' + conversationId + '/messages/' + id, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }

                removeMessageBubble(id);

                if (editingMessageId === String(id)) {
                    exitEditMode();
                }
            })
            .catch(function () {
                AppToast.error('Could not unsend that message. Please try again.');
            });
    }

    if (editTrigger) {
        editTrigger.addEventListener('click', function (event) {
            event.preventDefault();
            closeMessageActionsSheet();

            if (actionTargetId) {
                enterEditMode(actionTargetId, actionTargetBody);
            }
        });
    }

    if (unsendTrigger) {
        unsendTrigger.addEventListener('click', function (event) {
            event.preventDefault();
            closeMessageActionsSheet();

            const targetId = actionTargetId;

            if (!targetId) {
                return;
            }

            if (window.confirmAction) {
                window.confirmAction({
                    title: 'Unsend message?',
                    body: 'This removes it for both of you. This cannot be undone.',
                    onConfirm: function () { unsendMessage(targetId); },
                });
            } else {
                unsendMessage(targetId);
            }
        });
    }

    // "Simple: send + reload/poll" chat model, per explicit decision —
    // no websockets/broadcasting exist anywhere in this app. Polls only
    // while this tab is actually visible, so a chat left open in a
    // background tab doesn't keep hitting the server forever. Carries
    // read-receipt/edit/unsend sync alongside new messages — see
    // ChatController::poll()'s own comment for why all three ride one
    // request instead of separate endpoints/intervals.
    function poll() {
        if (document.hidden) {
            return;
        }

        fetch('/chats/' + conversationId + '/poll?after_id=' + lastMessageId + '&since=' + encodeURIComponent(lastSyncAt), {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                (data.messages || []).forEach(function (message) {
                    appendBubble(message, false);
                });

                (data.updated_messages || []).forEach(function (message) {
                    patchBubble(message);
                });

                (data.deleted_message_ids || []).forEach(function (id) {
                    removeMessageBubble(id);
                });

                if (typeof data.read_up_to === 'number') {
                    applyReadUpTo(data.read_up_to);
                }

                if (typeof data.can_send === 'boolean') {
                    applyCanSend(data.can_send, data.lock_reason);
                }

                if (data.server_time) {
                    lastSyncAt = data.server_time;
                }
            })
            .catch(function () {
                /* Best-effort — a missed poll just retries next interval. */
            });
    }

    const pollIntervalId = setInterval(poll, 4000);

    // Turbo's own script reactivation means this whole block re-runs
    // fresh on every visit to this page (each with its own new
    // setInterval) — but nothing about a plain setInterval is tied to
    // the page that started it, so without this it would keep polling
    // (and scrolling THE CURRENT page to the bottom via appendBubble's
    // own window.scrollTo, wherever the user has actually navigated to
    // since) for the rest of the session, and every later re-visit to
    // any conversation would stack yet another leaked copy on top.
    // turbo:before-render fires exactly once per navigation, right
    // before this page's body is replaced — the right moment to stop.
    document.addEventListener('turbo:before-render', function () {
        clearInterval(pollIntervalId);
    }, { once: true });

    window.scrollTo(0, document.body.scrollHeight);

});
</script>

@endsection
