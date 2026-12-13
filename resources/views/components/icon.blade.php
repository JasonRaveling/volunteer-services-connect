{{-- Rendered by App\View\Components\Icon. $inner comes from our own copied SVG files. --}}
<svg {{ $attributes->class(['icon', 'icon-'.$name]) }} width="1em" height="1em" fill="currentColor" viewBox="{{ $viewBox }}" @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif focusable="false">{!! $inner !!}</svg>
