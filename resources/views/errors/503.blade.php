@extends('errors.layout')
@section('code', '503')
@section('title', 'Back soon')
@section('heading', 'OtoCloud is being updated')
@section('body')
    <p>We’re installing an update and will be back in a few minutes. Your records are safe.</p>
@endsection
@section('actions')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Try again</button>
@endsection
