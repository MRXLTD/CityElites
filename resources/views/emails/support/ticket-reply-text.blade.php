Hello {!! $name !!},

{!! config('app.name') !!} Support replied to your request "{!! $ticket->subject !!}":

{!! $m->body ?? '(an attachment)' !!}

@if ($url)
Open the conversation: {!! $url !!}
@else
Reply to this email to carry on the conversation.
@endif
