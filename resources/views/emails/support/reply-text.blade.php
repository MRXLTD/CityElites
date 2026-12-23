Hello {!! $m->name !!},

{!! $m->reply !!}

{!! config('app.name') !!}

---
You wrote on {!! $m->created_at->format('j M Y') !!}:

{!! $m->message !!}
