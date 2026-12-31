{!! $heading !!}

{!! $line !!}

@foreach ($invitations as $i)
{!! $i['title'] !!}
{!! implode(' · ', array_filter([$i['brand'], $i['place'], $i['dates']])) !!}
{!! $i['url'] !!}

@endforeach
@if ($more > 0)
{{ $more === 1 ? w('And 1 more.') : w('And {more} more.', ['more' => $more]) }}

@endif
{!! $action['label'] !!}: {!! $action['url'] !!}

@include('emails.partials.foot-text')
{!! config('app.name') !!}
