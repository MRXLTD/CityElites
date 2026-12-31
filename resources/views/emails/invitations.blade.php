@extends('emails.layout')
{{-- The week's new invitations for a creator: photo, name, brand, place and dates. --}}
@section('title', $heading)
@section('preheader', collect($invitations)->pluck('title')->implode(', '))
@section('heading', $heading)
@section('body')
      @include('emails.partials.text', ['slot' => $line, 'gap' => 20])
      @foreach ($invitations as $i)
      <a href="{{ $i['url'] }}" style="display:block;margin:0 0 28px;text-decoration:none;color:#ffffff;">
        @if ($i['image'])
        <img src="{{ $i['image'] }}" width="464" alt="" style="display:block;width:100%;height:auto;border:0;border-radius:16px;">
        @endif
        <span style="display:block;margin-top:14px;font-size:19px;line-height:1.3;font-weight:500;letter-spacing:-0.3px;color:#ffffff;">{{ $i['title'] }}</span>
        <span style="display:block;margin-top:4px;font-size:14px;line-height:1.5;color:#b5b5b5;">{{ implode(' · ', array_filter([$i['brand'], $i['place']])) }}</span>
        <span style="display:block;font-size:14px;line-height:1.5;color:#e7f400;">{{ $i['dates'] }}</span>
      </a>
      @endforeach
      @if ($more > 0)
      @include('emails.partials.text', ['slot' => $more === 1 ? w('And 1 more.') : w('And {more} more.', ['more' => $more]), 'gap' => 20])
      @endif
      @include('emails.partials.button', $action)
@endsection
@section('sent', $sent)
@section('off', $off)
