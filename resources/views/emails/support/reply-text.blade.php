{!! w('Hello {name},', ['name' => $m->name]) !!}

{!! $m->reply !!}

{!! config('app.name') !!}

---
{!! w('You wrote on {date}', ['date' => $m->created_at->format('d.m.Y')]) !!}:

{!! $m->message !!}
