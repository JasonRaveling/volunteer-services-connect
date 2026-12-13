@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Add congregation</h1>
    <form method="POST" action="{{ route('congregations.store') }}">
        @csrf
        @include('congregations._form')
    </form>
</div>
@endsection
