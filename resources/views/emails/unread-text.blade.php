{!! $heading !!}

@foreach ($conversations as $c)
{!! $c['name'] !!} · {!! $c['title'] !!}
{!! $c['preview'] !!}
@if ($c['count'] > 1)
{{ w('+ {more} more', ['more' => $c['count'] - 1]) }}
@endif

@endforeach
{!! $action['label'] !!}: {!! $action['url'] !!}

@include('emails.partials.foot-text')
{!! config('app.name') !!}
