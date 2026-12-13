@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
    <h1 class="mt-0 mb-6 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Edit department</h1>
    <form method="POST" action="{{ route('departments.update', $department) }}" class="m-0">
        @csrf
        @method('PUT')
        @include('departments._form')
    </form>

    @include('departments._share')
</div>
@endsection
