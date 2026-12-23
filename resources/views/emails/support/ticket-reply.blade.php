@extends('emails.layout')
{{-- The team's answer, then a button into the conversation. --}}
@section('title', config('app.name').' Support replied')
@section('preheader', \Illuminate\Support\Str::limit((string) ($m->body ?? 'We sent you an attachment.'), 90))
@section('heading', 'Hello '.$name)
@section('body')
      <div style="margin:0 0 18px;font-size:15px;line-height:1.7;color:#e6e6e6;white-space:pre-line;">{{ $m->body ?? 'We sent you an attachment.' }}</div>
      <p style="margin:0 0 28px;font-size:13px;line-height:1.6;color:#8a8a8a;">In your request: {{ $ticket->subject }}</p>
      @include('emails.partials.button', ['url' => $url, 'label' => 'Open the conversation'])
@endsection
@section('note', 'Answer in the app: Me → Member Support.')
