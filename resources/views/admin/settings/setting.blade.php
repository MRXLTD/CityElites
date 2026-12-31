{{-- One line of `.env`, in words where it has them. --}}
@php
    $rule = $rules[$key] ?? null;
    $isSet = array_key_exists($key, $values);
    $value = (string) old('env.'.$key, $values[$key] ?? $rule['default'] ?? '');
    $label = \App\Support\AppSettings::label($key);
    $note = $rule['help'] ?? \App\Support\AppSettings::note($key);
    $on = in_array(strtolower($value), ['true', '1'], true);
    $switch = ($rule['type'] ?? null) === 'bool';
@endphp
<div class="setting {{ $switch ? 'is-switch' : '' }}" data-key="{{ strtolower($key.' '.$label) }}">
    <div>
        <label class="field-label" for="s-{{ $key }}">@if ($label){{ $label }}@else<code>{{ $key }}</code>@endif</label>
        <div class="field-help">{{ $note }} @if ($label)<code>{{ $key }}</code>@endif @if ($rule && ! $isSet)(default)@endif</div>
        @error('env.'.$key)<div class="field-error">{{ $message }}</div>@enderror
    </div>
    @if ($switch)
        <div class="switch"><input type="hidden" name="env[{{ $key }}]" value="false"><input id="s-{{ $key }}" type="checkbox" role="switch" class="tick" name="env[{{ $key }}]" value="true" @checked($on)></div>
    @elseif ($key === 'MAIL_SCHEME')
        <select id="s-{{ $key }}" name="env[{{ $key }}]" class="select">@foreach (array_unique([$value, '', 'smtp', 'smtps', 'null']) as $o)<option value="{{ $o }}" @selected($o === $value)>{{ ['' => 'By the port', 'null' => 'By the port', 'smtp' => 'STARTTLS (587)', 'smtps' => 'SSL/TLS (465)'][$o] ?? $o }}</option>@endforeach</select>
    @else
        <input id="s-{{ $key }}" type="{{ ['int' => 'number', 'url' => 'url'][$rule['type'] ?? ''] ?? 'text' }}" @if (($rule['type'] ?? '') === 'int') min="{{ $rule['min'] ?? 1 }}" @endif name="env[{{ $key }}]" class="input {{ $rule || in_array($key, ['APP_NAME', 'SUPPORT_EMAIL', 'MAIL_FROM_NAME', 'MAIL_FROM_ADDRESS'], true) ? '' : 'code' }} @error('env.'.$key) is-invalid @enderror" value="{{ $value }}" @unless ($isSet) placeholder="Not set" @endunless autocomplete="off" spellcheck="false">
    @endif
</div>
