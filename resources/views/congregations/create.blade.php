@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <h1 class="mt-0 mb-6 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Add congregation</h1>
    <form method="POST" action="{{ route('congregations.store') }}" class="m-0">
        @csrf
        @include('congregations._form')
    </form>
</div>
@endsection
