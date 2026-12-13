@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Edit volunteer</h1>
    <form method="POST" action="{{ route('volunteers.update', $volunteer) }}">
        @csrf
        @method('PUT')
        @include('volunteers._form')
    </form>
</div>
@endsection
