@extends('errors.layout')
@section('code', '403')
@section('title', 'No access')
@section('heading', 'You don’t have access to this page')
@section('body')
    <p>It belongs to another account, or your role can’t open it. If you followed a link from a colleague, sign in with your own account.</p>
@endsection
