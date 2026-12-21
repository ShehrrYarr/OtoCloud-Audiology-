@extends('errors.layout')
@section('code', '500')
@section('title', 'Something went wrong')
@section('heading', 'Something went wrong on our side')
@section('ref', \App\Http\Middleware\AssignRequestId::current() ?? '')
@section('body')
    <p>The error has been logged. Your saved records are safe; anything you hadn’t saved yet may need to be entered again.</p>
@endsection
@section('actions')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Try again</button>
    <a class="btn" href="{{ url('/') }}">OtoCloud home</a>
@endsection
