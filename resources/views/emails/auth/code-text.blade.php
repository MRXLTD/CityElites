{!! $heading !!}: {{ $code }}

{!! $intro !!} {!! w('It works for {minutes} minutes and only once.', ['minutes' => $minutes]) !!}
@if ($action)

{!! $action['intro'] !!}
{!! $action['url'] !!}
@endif

{!! $note !!}

{!! config('app.name') !!}
