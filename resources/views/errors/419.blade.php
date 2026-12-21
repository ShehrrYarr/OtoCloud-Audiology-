@extends('errors.layout')
@section('code', '419')
@section('title', 'Session expired')
@section('heading', 'Your session expired')
@section('body')
    <p>For your security, pages that stay open for a long time need a refresh before they can save. Reload and try again; you may need to sign in.</p>
@endsection
@section('actions')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Reload the page</button>
    <a class="btn" href="{{ url('/') }}">OtoCloud home</a>
@endsection
