{{-- Message bubbles only — shared between the initial page render
     (chat/show.blade.php's #chat-messages) and ChatController::
     olderMessages()'s "Show older messages" fragment, so a text/
     attachment/event-card bubble's markup lives in exactly one Blade
     template rather than also being hand-duplicated a third time
     (appendBubble()'s JS mirror, for poll()/send-response messages, is
     already the second copy — see its own comment). --}}
@foreach($messages as $message)
    @if($message->isEventCard())
        {{-- System "card" dividing the conversation by offer —
             theme-source/component-card-content.html's "Classic
             Card" pattern (overline/heading), given an icon badge
             since these are notifications, not something either
             party "said". Full-width, not floated like a speech
             bubble — see Conversation::logEvent(). --}}
        @php $eventAction = $message->isClickableEventCard() ? $message->eventAction($conversation, auth()->id()) : null; @endphp
        <div class="clearfix"></div>
        <div class="card card-style chat-event-card {{ $message->isClickableEventCard() ? 'chat-event-card-clickable' : '' }}"
             data-message-id="{{ $message->id }}"
             @if($message->isClickableEventCard())
                 @if($message->visit_id) data-visit-id="{{ $message->visit_id }}" @endif
                 @if($conversation->application_id) data-application-id="{{ $conversation->application_id }}" @endif
                 role="button"
             @endif>
            <div class="content d-flex align-items-center">
                <span class="icon icon-m rounded-m {{ $message->eventGradientClass() }} scale-box me-3">
                    <ion-icon name="{{ $message->eventIcon() }}"></ion-icon>
                </span>
                <div>
                    <h4 class="mb-0">{{ $message->eventTitleFor($conversation, auth()->id()) }}</h4>
                    @if($message->event_subtitle)
                        <p class="mb-0 opacity-60 font-11">{{ $message->event_subtitle }}</p>
                    @endif
                    @if($message->event_note)
                        <p class="mb-0 opacity-70 font-11 mt-1 fst-italic">&ldquo;{{ $message->event_note }}&rdquo;</p>
                    @endif
                </div>
                @if($eventAction)
                    {{-- Same "Complete Offer" (accent, primary) vs.
                         "Scheduled" (neutral, informational) pill
                         language as influencer/offers.blade.php's own
                         Upcoming Visits card — this is the same action,
                         just surfaced here too so the card itself makes
                         it obvious there's a sheet to open, not just a
                         bare chevron. --}}
                    <span class="badge rounded-s font-10 font-600 ms-auto text-nowrap d-inline-flex align-items-center {{ $eventAction['primary'] ? 'color-white bg-highlight' : 'bg-theme color-theme' }}">
                        {{ $eventAction['label'] }}
                        <ion-icon name="chevron-forward" class="ms-1" style="width:12px; height:12px;"></ion-icon>
                    </span>
                @endif
            </div>
        </div>
        <p class="font-10 opacity-50 mb-0 text-center">{{ $message->created_at->format('M j, g:i A') }}</p>
        <div class="clearfix"></div>
    @else
        @php
            $isOwn = $message->sender_user_id === auth()->id();
            $bubbleClass = $isOwn ? 'speech-left bg-highlight color-white' : 'speech-right color-theme';
            $canEdit = $isOwn && $message->isEditable();
            $canUnsend = $isOwn && $message->isUnsendable();
        @endphp

        {{-- Four bubble shapes: plain text, Photo/Camera (speach-image
             — vendor's own image-bubble variant), File, and Location
             — the latter two are custom layouts (.chat-attachment-file/
             .chat-attachment-location in app-theme.css), since nothing
             in theme-source has a ready-made pattern for either. Own
             bubbles carry data-can-edit/data-can-unsend so the tap
             handler below knows whether to open the Edit/Unsend sheet
             at all (both are time-boxed — see Message::isEditable()/
             isUnsendable()). --}}
        @if($message->attachment_type === 'photo')
            <div class="speech-bubble speach-image {{ $bubbleClass }}" data-message-id="{{ $message->id }}" @if($isOwn) data-can-edit="0" data-can-unsend="{{ $canUnsend ? '1' : '0' }}" @endif>
                <a href="#" class="chat-image-tap" data-url="{{ $message->attachmentUrl() }}">
                    <img src="{{ $message->attachmentUrl() }}" alt="Photo" loading="lazy">
                </a>
            </div>
        @elseif($message->attachment_type === 'file')
            <div class="speech-bubble {{ $bubbleClass }}" data-message-id="{{ $message->id }}" @if($isOwn) data-can-edit="0" data-can-unsend="{{ $canUnsend ? '1' : '0' }}" @endif>
                <a href="{{ $message->attachmentUrl() }}" download="{{ $message->attachment_name }}" class="chat-attachment-file">
                    <ion-icon name="document-text"></ion-icon>
                    <span class="chat-attachment-file-name">{{ $message->attachment_name }}</span>
                </a>
            </div>
        @elseif($message->attachment_type === 'location')
            <div class="speech-bubble {{ $bubbleClass }}" data-message-id="{{ $message->id }}" @if($isOwn) data-can-edit="0" data-can-unsend="{{ $canUnsend ? '1' : '0' }}" @endif>
                <a href="#" class="chat-attachment-location" data-lat="{{ $message->attachment_lat }}" data-lng="{{ $message->attachment_lng }}">
                    <ion-icon name="location"></ion-icon>
                    <span>Open to view</span>
                </a>
            </div>
        @else
            <div class="speech-bubble {{ $bubbleClass }}" data-message-id="{{ $message->id }}" @if($isOwn) data-can-edit="{{ $canEdit ? '1' : '0' }}" data-can-unsend="{{ $canUnsend ? '1' : '0' }}" data-body="{{ $message->body }}" @endif>
                {{ $message->body }}@if($message->edited_at) <span class="chat-edited-tag opacity-60">(edited)</span>@endif
            </div>
        @endif

        <p class="font-10 opacity-50 mb-0 {{ $isOwn ? 'text-end' : 'text-start' }}">
            {{ $message->created_at->format('g:i A') }}
            @if($isOwn)
                <ion-icon name="{{ $message->read_at ? 'checkmark-done-outline' : 'checkmark-outline' }}" class="chat-status-icon {{ $message->read_at ? 'chat-status-read' : '' }}" data-status-for="{{ $message->id }}"></ion-icon>
            @endif
        </p>
        <div class="clearfix"></div>
    @endif
@endforeach
