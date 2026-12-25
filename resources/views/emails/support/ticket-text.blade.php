{!! $ticket->user?->displayName() !!} ({!! $ticket->user?->email !!}) {!! $first ? 'asked for help in the app' : 'wrote in their Support request' !!} {!! $ticket->code !!}:

{!! $m->body ?? '(an attachment)' !!}

Answer in the admin: {!! $url !!}

Turn these emails off: {!! $off !!}
