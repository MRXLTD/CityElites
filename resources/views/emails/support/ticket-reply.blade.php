@extends('emails.layout')
{{-- The team's answer, then a button into the conversation. A suspended member has none: they answer by email. --}}
@section('title', \App\Domain\SupportDesk\SupportDesk::NAME.' replied')
@section('preheader', \Illuminate\Support\Str::limit((string) ($m->body ?? 'We sent you an attachment.'), 90))
@section('heading', 'Hello '.$name)
@section('body')
      <div style="margin:0 0 18px;font-size:15px;line-height:1.7;color:#e6e6e6;white-space:pre-line;">{{ $m->body ?? 'We sent you an attachment.' }}</div>
      <p style="margin:0 0 {{ $url ? 28 : 0 }}px;font-size:13px;line-height:1.6;color:#8a8a8a;">In your request: {{ $ticket->subject }}</p>
      @if ($url)
      @include('emails.partials.button', ['url' => $url, 'label' => 'Open the conversation'])
      @endif
@endsection
@section('note', $url ? 'Answer in the app: the conversation is in your Inbox.' : 'Reply to this email to carry on the conversation.')
