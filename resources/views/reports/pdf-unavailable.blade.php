@extends('errors.layout')
@section('code', '503')
@section('title', 'PDF unavailable')
@section('heading', 'The PDF couldn’t be generated')
@section('body')
    <p>The PDF service isn’t responding right now. The report itself is fine: open the print preview and use Print → Save as PDF.</p>
@endsection
@section('actions')
    <a class="btn btn-primary" href="{{ $previewUrl }}">Open the print preview</a>
@endsection
