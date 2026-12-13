@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Add department</h1>
    <form method="POST" action="{{ route('departments.store') }}">
        @csrf
        @include('departments._form')
    </form>
</div>
@endsection
