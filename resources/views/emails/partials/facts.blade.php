<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 26px;border-top:1px solid #1f1f1f;">
@foreach ($facts as $label => $value)
  <tr>
    <td style="padding:12px 16px 12px 0;border-bottom:1px solid #1f1f1f;font-size:14px;line-height:1.5;color:#8a8a8a;vertical-align:top;white-space:nowrap;">{{ w($label) }}</td>
    <td style="padding:12px 0;border-bottom:1px solid #1f1f1f;font-size:14px;line-height:1.5;color:#ffffff;text-align:right;">{{ $value }}</td>
  </tr>
@endforeach
</table>
