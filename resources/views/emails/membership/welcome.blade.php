<!doctype html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<title>Welcome to {{ config('app.name') }}</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;500;700&display=swap" rel="stylesheet">
</head>
{{-- Tables and inline styles: what every mail app draws the same. The card is the Standard finish. --}}
<body style="margin:0;padding:0;background:#0b0b0b;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">@if ($creator)Your membership is approved. Your card number is {{ $number }}.@else Your membership is approved.@endif</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0b0b0b;">
<tr><td align="center" style="padding:32px 16px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;background:#000000;border:1px solid #1f1f1f;border-radius:20px;overflow:hidden;">
    <tr><td style="height:6px;background:#f1fc00;font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:40px 36px 36px;font-family:'Plus Jakarta Sans',-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;">
      <div style="font-size:22px;font-weight:700;letter-spacing:-0.5px;color:#ffffff;">{{ $wordmark[0] }}<span style="color:#f1fc00;">{{ $wordmark[1] }}</span></div>
      <h1 style="margin:34px 0 12px;font-size:32px;line-height:1.15;font-weight:300;letter-spacing:-0.4px;color:#ffffff;">Welcome to the club, {{ $first }}</h1>
      @if ($creator)
      <p style="margin:0 0 28px;font-size:15px;line-height:1.6;color:#b5b5b5;">Your membership is approved. This is your card: show it when you arrive at a brand, and it is how they check you in.</p>
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-radius:18px;background:#f1fc00;background-image:linear-gradient(135deg,#f6ff4d 0%,#f1fc00 45%,#d9e300 100%);padding:22px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
          <tr>
            <td style="font-size:15px;font-weight:700;letter-spacing:-0.3px;color:#000000;">{{ $wordmark[0] }}{{ $wordmark[1] ? ' '.$wordmark[1] : '' }}</td>
            <td align="right" style="font-size:11px;font-weight:700;letter-spacing:0.18em;color:#000000;">MEMBER</td>
          </tr>
          <tr><td colspan="2" style="height:64px;font-size:0;line-height:0;">&nbsp;</td></tr>
          <tr><td colspan="2" style="font-size:24px;font-weight:300;letter-spacing:-0.3px;color:#000000;">{{ $name }}</td></tr>
          <tr><td colspan="2" style="padding-top:16px;font-size:10px;font-weight:700;letter-spacing:0.16em;color:#3a3d00;">CARD NUMBER</td></tr>
          <tr><td colspan="2" style="padding-top:4px;font-size:22px;font-weight:500;letter-spacing:0.08em;color:#000000;">{{ $number }}</td></tr>
        </table>
      </td></tr></table>
      <p style="margin:28px 0 14px;font-size:15px;line-height:1.6;color:#b5b5b5;">To begin, tap the button below: on your phone it opens the app, on a computer the website. Or choose <span style="color:#ffffff;">Activate your card</span> when you log in and enter your card number.</p>
      @else
      <p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#b5b5b5;">Your membership is approved. Log in with this email address: we will send you a code each time.</p>
      @endif
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"><tr><td align="center" style="border-radius:999px;background:#f1fc00;">
        <a href="{{ $url }}" style="display:block;padding:16px 24px;font-size:14px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#000000;text-decoration:none;border-radius:999px;">{{ $creator ? 'Activate your card' : 'Log in to '.config('app.name') }}</a>
      </td></tr></table>
      @if ($creator)
      <p style="margin:30px 0 0;padding-top:20px;border-top:1px solid #1f1f1f;font-size:13px;line-height:1.6;color:#8a8a8a;">Your card number activates your membership once. After that you log in with a code we email you. Keep this email to yourself until then.</p>
      @endif
    </td></tr>
  </table>
  <p style="max-width:520px;margin:18px auto 0;font-family:-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:12px;line-height:1.6;color:#6b6b6b;text-align:center;">Sent to {{ $user->email }} because your request to join {{ config('app.name') }} was approved.</p>
</td></tr>
</table>
</body>
</html>
