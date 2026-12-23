<div style="margin:{{ $top ?? 0 }}px 0 24px;padding:18px 20px;border-left:3px solid #2a2a2a;background:#0f0f0f;border-radius:0 12px 12px 0;">
  @if ($label ?? null)
  <p style="margin:0 0 8px;font-size:12px;letter-spacing:0.12em;text-transform:uppercase;color:#8a8a8a;">{{ $label }}</p>
  @endif
  <div style="margin:0;font-size:14px;line-height:1.6;color:#c4c4c4;white-space:pre-line;">{{ $slot }}</div>
</div>
