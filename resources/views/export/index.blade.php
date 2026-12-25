<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $name }}: your data</title>
{{-- Opened from a folder on the member's own computer: nothing here may need the web. --}}
<style>
  body { margin: 0; background: #fff; color: #111; font: 16px/1.5 -apple-system, "Segoe UI", Roboto, sans-serif; }
  main { max-width: 860px; margin: 0 auto; padding: 40px 20px 80px; }
  h1 { font-size: 30px; line-height: 1.2; margin: 0 0 8px; }
  h2 { font-size: 20px; margin: 48px 0 12px; }
  p { margin: 0; color: #555; }
  dl { display: grid; grid-template-columns: minmax(120px, 220px) 1fr; gap: 6px 20px; margin: 0; padding: 16px 0; border-top: 1px solid #ddd; }
  dt { color: #555; }
  dd { margin: 0; white-space: pre-line; overflow-wrap: anywhere; }
  @media (max-width: 560px) { dl { grid-template-columns: 1fr; gap: 0; } dd { margin-bottom: 10px; } }
</style>
</head>
<body>
<main>
  <h1>Your data</h1>
  <p>Everything {{ config('app.name') }} keeps about {{ $name }}, as of {{ $made->copy()->utc()->format('j F Y, H:i') }} UTC. The file data.json holds the same for a computer to read.</p>
  @foreach ($sections as $title => $records)
    <h2>{{ $title }}</h2>
    @forelse (array_is_list($records) ? $records : [$records] as $record)
      <dl>
        @foreach ($record as $label => $value)
          @continue($value === null || $value === '' || $value === [])
          <dt>{{ $label }}</dt>
          <dd>@if (is_string($value) && preg_match('#^(photos|messages|support)/[^/]+$#', $value))<a href="{{ $value }}">{{ basename($value) }}</a>@else{{ is_array($value) ? (array_is_list($value) ? implode("\n", $value) : json_encode($value)) : $value }}@endif</dd>
        @endforeach
      </dl>
    @empty
      <p>Nothing.</p>
    @endforelse
  @endforeach
</main>
</body>
</html>
