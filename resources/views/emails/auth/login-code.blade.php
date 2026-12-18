<!doctype html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<title>{{ $code }} is your {{ config('app.name') }} {{ $join ? 'confirmation' : 'login' }} code</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;500;700&display=swap" rel="stylesheet">
</head>
{{-- Tables and inline styles: what every mail app draws the same. $join: a brand registering (no button). --}}
<body style="margin:0;padding:0;background:#0b0b0b;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">Your {{ $join ? 'confirmation' : 'login' }} code is {{ $code }}. It works for {{ $minutes }} minutes.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0b0b0b;">
<tr><td align="center" style="padding:32px 16px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;background:#000000;border:1px solid #1f1f1f;border-radius:20px;overflow:hidden;">
    <tr><td style="height:6px;background:#f1fc00;font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:40px 36px 36px;font-family:'Plus Jakarta Sans',-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;">
      <div style="font-size:22px;font-weight:700;letter-spacing:-0.5px;color:#ffffff;">{{ $wordmark[0] }}<span style="color:#f1fc00;">{{ $wordmark[1] }}</span></div>
      <h1 style="margin:34px 0 12px;font-size:32px;line-height:1.15;font-weight:300;letter-spacing:-0.4px;color:#ffffff;">{{ $join ? 'Confirm your email' : 'Your login code' }}</h1>
      <p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#b5b5b5;">{{ $join ? 'Enter this code on the website to open your brand account.' : 'Enter this code in the app or on the website.' }} It works for {{ $minutes }} minutes and only once.</p>
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
        @foreach (str_split($code) as $digit)
        <td style="padding:0 {{ $loop->last ? 0 : 8 }}px 0 0;"><div style="width:48px;height:60px;line-height:60px;text-align:center;border-radius:12px;background:#141414;border:1px solid #2a2a2a;font-size:30px;font-weight:500;color:#f1fc00;">{{ $digit }}</div></td>
        @endforeach
      </tr></table>
      @if ($url)
      <p style="margin:30px 0 14px;font-size:15px;line-height:1.6;color:#b5b5b5;">Or log in with one tap:</p>
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"><tr><td align="center" style="border-radius:999px;background:#f1fc00;">
        <a href="{{ $url }}" style="display:block;padding:16px 24px;font-size:14px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#000000;text-decoration:none;border-radius:999px;">Log in to {{ config('app.name') }}</a>
      </td></tr></table>
      @endif
      <p style="margin:30px 0 0;padding-top:20px;border-top:1px solid #1f1f1f;font-size:13px;line-height:1.6;color:#8a8a8a;">{{ $join ? 'Didn’t ask for this? You can ignore it: no account is opened without the code.' : 'Didn’t ask for this? You can ignore it: nobody can log in without the code or the button. Never share them, not even with us.' }}</p>
    </td></tr>
  </table>
  <p style="max-width:520px;margin:18px auto 0;font-family:-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:12px;line-height:1.6;color:#6b6b6b;text-align:center;">Sent because someone {{ $join ? 'registered a brand on '.config('app.name').' with' : 'asked to log in to '.config('app.name').' as' }} {{ $email }}.</p>
</td></tr>
</table>
</body>
</html>
