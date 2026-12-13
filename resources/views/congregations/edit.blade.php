@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Edit congregation</h1>
    <form method="POST" action="{{ route('congregations.update', $congregation) }}">
        @csrf
        @method('PUT')
        @include('congregations._form')
    </form>
</div>
@endsection
