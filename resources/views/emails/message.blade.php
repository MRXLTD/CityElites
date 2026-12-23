@extends('emails.layout')
{{-- A plain message: paragraphs, an optional button. --}}
@section('title', $heading)
@section('preheader', $lines[0])
@section('heading', $heading)
@section('body')
      @foreach ($lines as $line)
      @include('emails.partials.text', ['slot' => $line, 'gap' => $loop->last && ! ($action ?? null) ? 0 : 16])
      @endforeach
      @if ($action ?? null)
      @include('emails.partials.button', $action)
      @endif
@endsection
@if ($note ?? null)
@section('note', $note)
@endif
@if ($sent ?? null)
@section('sent', $sent)
@endif
