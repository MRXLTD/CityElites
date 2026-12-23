Hello {!! $name !!},

{!! config('app.name') !!} Support replied to your request "{!! $ticket->subject !!}":

{!! $m->body ?? '(an attachment)' !!}

Open the conversation: {!! $url !!}
