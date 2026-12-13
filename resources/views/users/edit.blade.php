@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Edit user</h1>
    <form method="POST" action="{{ route('users.update', $user) }}">
        @csrf
        @method('PUT')
        @include('users._form')
    </form>
</div>
@endsection
