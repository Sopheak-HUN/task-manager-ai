@props(['status'])

@php
// Keep in sync with STATUS_BADGE_CLASSES in resources/js/tasks.js, which swaps these after an inline status change.
$classes = match ($status->value) {
    'in_progress' => 'bg-blue-100 text-blue-800',
    'done' => 'bg-green-100 text-green-800',
    default => 'bg-gray-100 text-gray-800',
};
@endphp

<span data-task-status-badge {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium '.$classes]) }}>
    {{ $status->label() }}
</span>
