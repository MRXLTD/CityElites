{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($action ?? null)
{!! $action['label'] !!}: {!! $action['url'] !!}

@endif
@if ($note ?? null)
{!! $note !!}

@endif
{!! config('app.name') !!}
