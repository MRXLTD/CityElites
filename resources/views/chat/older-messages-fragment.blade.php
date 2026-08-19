{{-- ChatController::olderMessages()'s own response shape — the actual
     bubbles (chat.messages-list, shared with the initial page render)
     wrapped in a marker div carrying whether there's a FURTHER page
     beyond this one, so chat/show.blade.php's "Show older messages"
     click handler knows whether to keep the button visible after
     splicing this batch in, without needing a second request just to
     find out. --}}
<div data-has-older="{{ $hasOlderMessages ? '1' : '0' }}">
    @include('chat.messages-list')
</div>
