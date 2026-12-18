@if ($join)
Your {{ config('app.name') }} confirmation code: {{ $code }}

Enter it on the website to open your brand account. It works for {{ $minutes }} minutes and only once.

Didn't ask for this? You can ignore it: no account is opened without the code.
@else
Your {{ config('app.name') }} login code: {{ $code }}

Enter it in the app or on the website to log in. It works for {{ $minutes }} minutes and only once.

Or log in with one tap:
{{ $url }}

Didn't ask for this? You can ignore it: nobody can log in without the code or the link. Never share them, not even with us.

@endif

{{ config('app.name') }}
