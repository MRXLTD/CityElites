@extends('emails.layout')
{{-- Any email that carries a code, with or without a button (see App\Mail\Concerns\SendsCode). --}}
@section('title', $code.' · '.$heading)
@section('preheader', w('Your code is {code}. It works for {minutes} minutes.', ['code' => $code, 'minutes' => $minutes]))
@section('heading', $heading)
@section('body')
      @include('emails.partials.text', ['slot' => $intro.' '.w('It works for {minutes} minutes and only once.', ['minutes' => $minutes])])
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="table-layout:fixed;max-width:{{ strlen($code) * 56 }}px;"><tr>
        @foreach (str_split($code) as $digit)
        <td width="{{ intdiv(100, strlen($code)) }}%" style="padding:0 3px;"><div style="height:58px;line-height:58px;text-align:center;border-radius:12px;background:#141414;border:1px solid #2a2a2a;font-size:28px;font-weight:500;color:#e7f400;">{{ $digit }}</div></td>
        @endforeach
      </tr></table>
      @if ($action)
      <p style="margin:30px 0 14px;font-size:15px;line-height:1.6;color:#b5b5b5;">{{ $action['intro'] }}</p>
      @include('emails.partials.button', ['url' => $action['url'], 'label' => $action['label']])
      @endif
@endsection
@section('note', $note)
@section('sent', $sent)
