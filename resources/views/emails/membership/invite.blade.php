Hello {{ $request->name }},

Good news: your request to join {{ config('app.name') }} has been approved.

Choose a password to activate your membership:
{{ $url }}

This link works once and expires on {{ $request->invite_expires_at->format('j F Y') }}.

See you inside,
The {{ config('app.name') }} team
