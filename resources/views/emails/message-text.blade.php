{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($facts ?? [])
@foreach ($facts as $label => $value)
{!! w($label) !!}: {!! $value !!}
@endforeach

@endif
@if ($action ?? null)
{!! $action['label'] !!}: {!! $action['url'] !!}

@endif
@if ($note ?? null)
{!! $note !!}

@endif
@include('emails.partials.foot-text')
{!! config('app.name') !!}
