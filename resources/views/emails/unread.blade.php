@extends('emails.layout')
{{-- Messages nobody has read for an hour, by conversation. --}}
@section('title', $heading)
@section('preheader', $conversations[0]['preview'])
@section('heading', $heading)
@section('body')
      @foreach ($conversations as $c)
      @include('emails.partials.quote', ['label' => $c['name'].' · '.$c['title'], 'slot' => $c['preview'].($c['count'] > 1 ? "\n".w('+ {more} more', ['more' => $c['count'] - 1]) : ''), 'top' => $loop->first ? 8 : 0])
      @endforeach
      @include('emails.partials.button', $action)
@endsection
@section('sent', $sent)
@section('off', $off)
