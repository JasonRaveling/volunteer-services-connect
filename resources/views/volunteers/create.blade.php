@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Add volunteer</h1>
    <form method="POST" action="{{ route('volunteers.store') }}">
        @csrf
        @include('volunteers._form')
    </form>
</div>
@endsection
