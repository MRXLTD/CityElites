@extends('emails.layout')
{{-- The reply, then the member's own message quoted. --}}
@section('title', w('Re: your message to {app}'))
@section('preheader', \Illuminate\Support\Str::limit((string) $m->reply, 90))
@section('heading', w('Hello {name}', ['name' => $m->name]))
@section('body')
      <div style="margin:0 0 30px;font-size:15px;line-height:1.7;color:#e6e6e6;white-space:pre-line;">{{ $m->reply }}</div>
      @include('emails.partials.quote', ['label' => w('You wrote on {date}', ['date' => $m->created_at->format('d.m.Y')]), 'slot' => $m->message])
@endsection
@section('note', w('Reply to this email to carry on the conversation.'))
