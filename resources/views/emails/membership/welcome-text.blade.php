{!! w('Welcome to the club, {first}', ['first' => $first]) !!}

@if ($creator)
{!! w('Your membership is approved. This is your card: show it when you arrive at a brand, and it is how they check you in.') !!}

{!! w('Card number') !!}: {!! $number !!}

{!! w('To begin, open this link: on your phone it opens the app, on a computer the website. Or choose “Activate your card” when you log in and enter your card number.') !!}
{!! $url !!}

{!! w('Your card number activates your membership once. After that you log in with a code we email you. Keep this email to yourself until then.') !!}
@elseif ($here)
{!! w('We’ve looked at your brand and approved it. You can publish invitations and invite creators now.') !!}
{!! $url !!}
@else
{!! w('Your membership is approved. Log in with this email address: we will send you a code each time.') !!}
{!! $url !!}
@endif

{!! config('app.name') !!}
