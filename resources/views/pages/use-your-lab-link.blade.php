@extends('errors.layout')
@section('title', 'Use your lab’s link')
@section('heading', 'Sign in from your lab’s own page')
@section('body')
    <p>Every lab on OtoCloud has its own sign-in page, for its staff and its patients. Use the link your lab gave you; it looks like <strong>{{ url('your-lab-name') }}</strong>.</p>
    <p>Not sure of the link? Ask your lab, or your OtoCloud contact.</p>
@endsection
@section('actions')
    <a class="btn btn-primary" href="{{ route('home') }}">OtoCloud home</a>
@endsection
