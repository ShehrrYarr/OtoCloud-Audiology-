@extends('errors.layout')
@section('code', '429')
@section('title', 'Too many requests')
@section('heading', 'Too many attempts')
@section('body')
    @php($retry = (int) ($exception?->getHeaders()['Retry-After'] ?? 60))
    <p>Please wait {{ $retry >= 120 ? ceil($retry / 60).' minutes' : ($retry > 60 ? 'about two minutes' : 'a minute') }} before trying again.</p>
@endsection
