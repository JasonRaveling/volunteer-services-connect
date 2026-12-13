@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-3xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:mt-0 tw:mb-6 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Edit congregation</h1>
    <form method="POST" action="{{ route('congregations.update', $congregation) }}" class="tw:m-0">
        @csrf
        @method('PUT')
        @include('congregations._form')
    </form>
</div>
@endsection
