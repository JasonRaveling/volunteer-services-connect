@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Edit department</h1>
    <form method="POST" action="{{ route('departments.update', $department) }}">
        @csrf
        @method('PUT')
        @include('departments._form')
    </form>

    @include('departments._share')
</div>
@endsection
