@extends('layout')
@section('title', 'Scan')
@section('content')
<a class="back-link" href="{{ route('scan') }}">&larr; Next scan</a>
@include('partials.profile')
@endsection
