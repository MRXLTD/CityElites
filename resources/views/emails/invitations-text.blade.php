{!! $heading !!}

{!! $line !!}

@foreach ($invitations as $i)
{!! $i['title'] !!}
{!! implode(' · ', array_filter([$i['brand'], $i['place'], $i['dates']])) !!}
{!! $i['url'] !!}

@endforeach
@if ($more > 0)
And {{ $more }} more.

@endif
{!! $action['label'] !!}: {!! $action['url'] !!}

@include('emails.partials.foot-text')
{!! config('app.name') !!}
