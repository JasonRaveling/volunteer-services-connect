@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-3xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:mt-0 tw:mb-6 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Edit department</h1>
    <form method="POST" action="{{ route('departments.update', $department) }}" class="tw:m-0">
        @csrf
        @method('PUT')
        @include('departments._form')
    </form>

    @include('departments._share')
</div>
@endsection
