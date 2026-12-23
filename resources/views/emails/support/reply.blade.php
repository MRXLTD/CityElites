@extends('emails.layout')
{{-- The reply, then the member's own message quoted. --}}
@section('title', 'Re: your message to '.config('app.name'))
@section('preheader', \Illuminate\Support\Str::limit((string) $m->reply, 90))
@section('heading', 'Hello '.$m->name)
@section('body')
      <div style="margin:0 0 30px;font-size:15px;line-height:1.7;color:#e6e6e6;white-space:pre-line;">{{ $m->reply }}</div>
      @include('emails.partials.quote', ['label' => 'You wrote on '.$m->created_at->format('j M Y'), 'slot' => $m->message])
@endsection
@section('note', 'Reply to this email to carry on the conversation.')
