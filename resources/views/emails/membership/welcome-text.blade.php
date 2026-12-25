Welcome to the club, {!! $first !!}

Your {!! config('app.name') !!} membership is approved.
@if ($creator)

Your card number: {!! $number !!}

To begin, open this link: on your phone it opens the app, on a computer the website. Or choose "Activate your card" when you log in and enter your card number.
{!! $url !!}

Your card number activates your membership once. After that you log in with a code we email you.
@elseif ($here)

We've looked at your brand and approved it. You can publish invitations and invite creators now.
{!! $url !!}
@else

Log in with this email address: we will send you a code each time.
{!! $url !!}
@endif

{!! config('app.name') !!}
