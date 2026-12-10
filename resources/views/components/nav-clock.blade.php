{{-- Filled in by resources/js/clock.js with the visitor's local date, time and timezone. --}}
<time data-nav-clock {{ $attributes->merge(['class' => 'flex flex-col text-xs leading-tight text-gray-500']) }}>
    <span class="font-medium text-gray-700"><span lang="km" data-nav-clock-time></span> · <span lang="km" data-nav-clock-date></span></span>
    <span data-nav-clock-zone></span>
</time>
