{!! w('Hello {name},', ['name' => $name]) !!}

{!! w('{team} replied to your request “{subject}”:', ['team' => w(\App\Domain\SupportDesk\SupportDesk::NAME), 'subject' => $ticket->subject]) !!}

{!! $m->body ?? w('We sent you an attachment.') !!}

@if ($url)
{!! w('Open the conversation') !!}: {!! $url !!}
@else
{!! w('Reply to this email to carry on the conversation.') !!}
@endif
