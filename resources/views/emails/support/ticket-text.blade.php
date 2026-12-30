{!! $ticket->from() !!} ({!! $ticket->user?->email !!}) {!! $first ? 'asked for help in the app' : 'wrote in their Support request' !!} {!! $ticket->code !!}@if ($about = \App\Domain\SupportDesk\SupportDesk::topicLabel($ticket->topic)) ({!! $about !!})@endif:

{!! $m->body ?? '(an attachment)' !!}

Answer in the admin: {!! $url !!}

Turn these emails off: {!! $off !!}
