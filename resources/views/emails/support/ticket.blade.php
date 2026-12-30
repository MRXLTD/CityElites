@extends('emails.layout')
{{-- To the team: what a member wrote. --}}
@section('title', 'Support '.$ticket->code)
@section('preheader', \Illuminate\Support\Str::limit((string) ($m->body ?? 'An attachment'), 90))
@section('heading', $first ? 'New support request' : 'New message in '.$ticket->code)
@section('body')
      @include('emails.partials.text', ['slot' => $ticket->from().' ('.$ticket->user?->email.') wrote:', 'gap' => 16])
      @include('emails.partials.quote', ['label' => \App\Domain\SupportDesk\SupportDesk::topicLabel($ticket->topic) ?? $ticket->subject, 'slot' => $m->body ?? '(an attachment)'])
      @include('emails.partials.button', ['url' => $url, 'label' => 'Answer in the admin'])
@endsection
@section('sent', 'Request '.$ticket->code)
@section('off', $off)
