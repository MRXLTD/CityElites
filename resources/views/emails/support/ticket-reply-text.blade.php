Hello {!! $name !!},

{!! \App\Domain\SupportDesk\SupportDesk::NAME !!} replied to your request "{!! $ticket->subject !!}":

{!! $m->body ?? '(an attachment)' !!}

@if ($url)
Open the conversation: {!! $url !!}
@else
Reply to this email to carry on the conversation.
@endif
