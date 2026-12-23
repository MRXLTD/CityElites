{!! $heading !!}: {{ $code }}

{!! $intro !!} It works for {{ $minutes }} minutes and only once.
@if ($action)

{!! $action['intro'] !!}
{!! $action['url'] !!}
@endif

{!! $note !!}

{!! config('app.name') !!}
