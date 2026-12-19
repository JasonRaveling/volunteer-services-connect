@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Users</h1>
        <x-button variant="primary" :href="route('users.create')"><x-icon name="add-inline" class="size-4" />Add user</x-button>
    </div>

    @include('partials.two-factor-prompt')

    <x-table caption="Users" id="users-table">
        <x-slot:head>
            <x-table.th>Name</x-table.th>
            <x-table.th>Email</x-table.th>
            <x-table.th>Role</x-table.th>
            <x-table.th>Two-factor</x-table.th>
            <x-table.th class="text-right"><span class="sr-only">Actions</span></x-table.th>
        </x-slot:head>

        @foreach ($users as $user)
            <x-table.row>
                <x-table.th scope="row">
                    {{ $user->name }}
                    @if ($user->id === auth()->id())
                        <x-badge class="ml-1">You</x-badge>
                    @endif
                </x-table.th>
                <x-table.td>{{ $user->email }}</x-table.td>
                <x-table.td>
                    @if ($user->is_admin)
                        <x-badge variant="accent">Admin</x-badge>
                    @else
                        —
                    @endif
                </x-table.td>
                <x-table.td>
                    @if ($user->hasTwoFactorEnabled())
                        <x-badge variant="success">On</x-badge>
                    @else
                        <x-badge>Off</x-badge>
                        @if ($user->is_admin)
                            <span class="sr-only"> (recommended for admins)</span>
                        @endif
                    @endif
                </x-table.td>
                <x-table.td actions>
                    <div class="inline-flex gap-1">
                        <x-icon-button icon="edit" :label="'Edit '.$user->name" :href="route('users.edit', $user)" />
                        @unless ($user->id === auth()->id())
                            <form method="POST" action="{{ route('users.destroy', $user) }}" class="m-0" data-confirm="Delete {{ $user->name }}?">
                                @csrf
                                @method('DELETE')
                                <x-icon-button icon="delete" variant="danger" type="submit" :label="'Delete '.$user->name" />
                            </form>
                        @endunless
                    </div>
                </x-table.td>
            </x-table.row>
        @endforeach
    </x-table>
</div>
@endsection
