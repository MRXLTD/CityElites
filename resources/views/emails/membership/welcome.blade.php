@extends('emails.layout')
{{-- The card is the Standard finish. --}}
@section('title', w('Welcome to {app}'))
@section('preheader', $creator ? w('Your membership is approved. Your card number is {number}.', ['number' => $number]) : w('Your membership is approved.'))
@section('heading', w('Welcome to the club, {first}', ['first' => $first]))
@section('body')
      @if ($creator)
      @include('emails.partials.text', ['slot' => w('Your membership is approved. This is your card: show it when you arrive at a brand, and it is how they check you in.')])
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-radius:18px;background:#e7f400;background-image:linear-gradient(135deg,#ecff4d 0%,#e7f400 45%,#d0db00 100%);padding:22px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
          <tr>
            <td style="font-size:15px;font-weight:700;letter-spacing:-0.3px;color:#000000;">{{ trim(implode(' ', $wordmark)) }}</td>
            <td align="right" style="font-size:11px;font-weight:700;letter-spacing:0.18em;color:#000000;">{{ mb_strtoupper(w('Member')) }}</td>
          </tr>
          <tr><td colspan="2" style="height:64px;font-size:0;line-height:0;">&nbsp;</td></tr>
          <tr><td colspan="2" style="font-size:24px;font-weight:500;letter-spacing:-0.3px;color:#000000;">{{ $name }}</td></tr>
          <tr><td colspan="2" style="padding-top:16px;font-size:10px;font-weight:700;letter-spacing:0.16em;color:#3a3d00;">{{ mb_strtoupper(w('Card number')) }}</td></tr>
          <tr><td colspan="2" style="padding-top:4px;font-size:22px;font-weight:500;letter-spacing:0.08em;color:#000000;">{{ $number }}</td></tr>
        </table>
      </td></tr></table>
      <p style="margin:28px 0 14px;font-size:15px;line-height:1.6;color:#b5b5b5;">{{ w('To begin, tap the button below: on your phone it opens the app, on a computer the website. Or choose “Activate your card” when you log in and enter your card number.') }}</p>
      @elseif ($here)
      @include('emails.partials.text', ['slot' => w('We’ve looked at your brand and approved it. You can publish invitations and invite creators now.')])
      @else
      @include('emails.partials.text', ['slot' => w('Your membership is approved. Log in with this email address: we will send you a code each time.')])
      @endif
      @include('emails.partials.button', ['url' => $url, 'label' => $creator ? w('Activate your card') : ($here ? w('Create your first invitation') : w('Log in to {app}'))])
@endsection
@if ($creator)
@section('note', w('Your card number activates your membership once. After that you log in with a code we email you. Keep this email to yourself until then.'))
@endif
@section('sent', w('Sent to {email} because your request to join was approved.', ['email' => $user->email]))
