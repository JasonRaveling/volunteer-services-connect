{{-- Inline text link (T-048 §2 link colours): indigo and underlined, so it isn't told apart
     by colour alone. <x-link :href="route('profile.edit')">Back to profile</x-link> --}}
@props(['href'])

<a href="{{ $href }}" {{ $attributes->class('font-medium text-indigo-600 underline underline-offset-2 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300') }}>{{ $slot }}</a>
