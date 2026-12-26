Hello {!! $m->name !!},

{!! $m->reply !!}

{!! config('app.name') !!}

---
You wrote on {!! $m->created_at->format('d/m/Y') !!}:

{!! $m->message !!}
