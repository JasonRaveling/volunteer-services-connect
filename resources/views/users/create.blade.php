@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Add user</h1>
    <form method="POST" action="{{ route('users.store') }}">
        @csrf
        @include('users._form')
    </form>
</div>
@endsection
