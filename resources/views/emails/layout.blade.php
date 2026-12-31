@php
    // The one design every email shares (user decision 2026-12-23): the crown and the name on
    // black, one heading, the message, then a quiet note. Tables and inline styles: what every
    // mail app draws the same. Sections: title, preheader, heading, body, note, sent, off (the link that turns its kind off).
    [$markLead, $markAccent] = \App\Mail\LoginCodeMail::wordmark((string) config('app.name'));
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<title>@yield('title')</title>
{{-- Outlook would fall back to Times New Roman if it read this. --}}
<!--[if !mso]><!-->
<style>{!! "@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url('".route('mail-font')."') format('woff2');}" !!}</style>
<!--<![endif]-->
</head>
<body style="margin:0;padding:0;background:#0b0b0b;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">@yield('preheader')</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0b0b0b;">
<tr><td align="center" style="padding:32px 16px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;background:#000000;border:1px solid #1f1f1f;border-radius:20px;overflow:hidden;">
    <tr><td style="height:6px;background:#e7f400;font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:36px 28px 32px;font-family:'Plus Jakarta Sans',-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
        <td style="padding-right:9px;vertical-align:middle;"><img src="{{ url('/gfx/images/brand/mark-email.png') }}" width="30" height="20" alt="" style="display:block;border:0;"></td>
        <td style="vertical-align:middle;font-size:22px;line-height:26px;font-weight:800;letter-spacing:-0.4px;color:#ffffff;">{{ $markLead }}@if ($markAccent) <span style="color:#e7f400;">{{ $markAccent }}</span>@endif</td>
      </tr></table>
      <h1 style="margin:32px 0 14px;font-size:30px;line-height:1.15;font-weight:700;letter-spacing:-0.3px;color:#ffffff;">@yield('heading')</h1>
      @yield('body')
      @hasSection('note')
      <p style="margin:30px 0 0;padding-top:20px;border-top:1px solid #1f1f1f;font-size:13px;line-height:1.6;color:#8a8a8a;">@yield('note')</p>
      @endif
    </td></tr>
  </table>
  <p style="max-width:520px;margin:18px auto 0;font-family:-apple-system,'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:12px;line-height:1.6;color:#7a7a7a;text-align:center;">@hasSection('sent')@yield('sent')<br>@endif

    @hasSection('off')<a href="@yield('off')" style="color:#9a9a9a;text-decoration:underline;">{{ w('Turn these emails off') }}</a><br>@endif

    {{ config('app.name') }}</p>
</td></tr>
</table>
</body>
</html>
