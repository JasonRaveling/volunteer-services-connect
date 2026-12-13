{{-- Inline text link (T-048 §2 link colours): indigo and underlined, so it isn't told apart
     by colour alone. <x-link :href="route('profile.edit')">Back to profile</x-link> --}}
@props(['href'])

<a href="{{ $href }}" {{ $attributes->class('tw:font-medium tw:text-indigo-600 tw:underline tw:underline-offset-2 tw:hover:text-indigo-700 tw:dark:text-indigo-400 tw:dark:hover:text-indigo-300') }}>{{ $slot }}</a>
