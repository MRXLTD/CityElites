<!doctype html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<title>{{ config('app.name') }} Support replied</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;500;700&display=swap" rel="stylesheet">
</head>
{{-- The login email's look; the team's answer, then a button into the conversation. --}}
<body style="margin:0;padding:0;background:#0b0b0b;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0b0b0b;">
<tr><td align="center" style="padding:32px 16px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;background:#000000;border:1px solid #1f1f1f;border-radius:20px;overflow:hidden;">
    <tr><td style="height:6px;background:#f1fc00;font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:40px 36px 36px;font-family:'Plus Jakarta Sans',-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;">
      <div style="font-size:22px;font-weight:700;letter-spacing:-0.5px;color:#ffffff;">{{ $wordmark[0] }}<span style="color:#f1fc00;">{{ $wordmark[1] }}</span></div>
      <h1 style="margin:34px 0 18px;font-size:32px;line-height:1.15;font-weight:300;letter-spacing:-0.4px;color:#ffffff;">Hello {{ $name }}</h1>
      <div style="margin:0;font-size:15px;line-height:1.7;color:#e6e6e6;white-space:pre-line;">{{ $m->body ?? 'We sent you an attachment.' }}</div>
      <p style="margin:24px 0 0;font-size:15px;line-height:1.6;color:#b5b5b5;">{{ config('app.name') }}</p>
      <p style="margin:0 0 0;font-size:13px;line-height:1.6;color:#8a8a8a;">In your request: {{ $ticket->subject }}</p>
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 0;"><tr><td style="background:#f1fc00;border-radius:999px;">
        <a href="{{ $url }}" style="display:block;padding:16px 24px;font-size:14px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#000000;text-decoration:none;border-radius:999px;">Open the conversation</a>
      </td></tr></table>
      <p style="margin:30px 0 0;padding-top:20px;border-top:1px solid #1f1f1f;font-size:13px;line-height:1.6;color:#8a8a8a;">Answer in the app: Me → Support.</p>
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
