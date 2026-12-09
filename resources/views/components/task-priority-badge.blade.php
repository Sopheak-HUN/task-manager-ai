@props(['priority'])

@php
$classes = match ($priority->value) {
    'high' => 'bg-red-100 text-red-800',
    'low' => 'bg-gray-100 text-gray-600',
    default => 'bg-yellow-100 text-yellow-800',
};
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium '.$classes]) }}>
    {{ $priority->label() }}
</span>
