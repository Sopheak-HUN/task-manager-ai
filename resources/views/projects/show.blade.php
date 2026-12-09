<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">
                    {{ $project->name }}
                </h2>
                @if (filled($project->description))
                    <p class="mt-1 text-sm text-gray-600 whitespace-pre-line">{{ $project->description }}</p>
                @endif
            </div>

            <div class="flex items-center gap-3">
                <x-secondary-link :href="route('projects.edit', $project)">{{ __('Edit') }}</x-secondary-link>

                <form method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('{{ __('Delete this project and all of its tasks?') }}')">
                    @csrf
                    @method('DELETE')
                    <x-danger-button>{{ __('Delete') }}</x-danger-button>
                </form>
            </div>
        </div>
    </x-slot>

    @php
        $statusValues = collect($statuses)->map(fn ($case) => $case->value);
        $activeStatus = $statusValues->contains($status) ? $status : null;
        $tabClasses = fn (bool $active) => $active
            ? 'border-indigo-500 text-indigo-600'
            : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            <div class="bg-white shadow-sm sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-200 px-6">
                    <nav class="-mb-px flex flex-wrap gap-6" aria-label="{{ __('Filter tasks by status') }}">
                        <a href="{{ route('projects.show', $project) }}"
                           class="border-b-2 px-1 py-4 text-sm font-medium {{ $tabClasses($activeStatus === null) }}"
                           @if ($activeStatus === null) aria-current="page" @endif>
                            {{ __('All') }}
                        </a>
                        @foreach ($statuses as $case)
                            <a href="{{ route('projects.show', [$project, 'status' => $case->value]) }}"
                               class="border-b-2 px-1 py-4 text-sm font-medium {{ $tabClasses($activeStatus === $case->value) }}"
                               @if ($activeStatus === $case->value) aria-current="page" @endif>
                                {{ $case->label() }}
                            </a>
                        @endforeach
                    </nav>

                    <div class="py-3">
                        <x-primary-link :href="route('projects.tasks.create', $project)">{{ __('New task') }}</x-primary-link>
                    </div>
                </div>

                @if ($tasks->isEmpty())
                    <div class="p-10 text-center">
                        <h3 class="text-lg font-medium text-gray-900">{{ __('No tasks here') }}</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            {{ $activeStatus === null ? __('Add the first task to this project.') : __('No tasks have this status.') }}
                        </p>
                        <div class="mt-6">
                            <x-primary-link :href="route('projects.tasks.create', $project)">{{ __('New task') }}</x-primary-link>
                        </div>
                    </div>
                @else
                    <ul class="divide-y divide-gray-200">
                        @foreach ($tasks as $task)
                            @php
                                $isPastDue = $task->due_date !== null && $task->due_date->lt(today());
                                $isOverdue = $isPastDue && $task->status->value !== 'done';
                            @endphp

                            <li data-task-row class="px-6 py-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-base font-medium text-gray-900">{{ $task->title }}</h3>
                                            <x-task-priority-badge :priority="$task->priority" />
                                            <x-task-status-badge :status="$task->status" />
                                        </div>

                                        @if (filled($task->description))
                                            <p class="mt-1 text-sm text-gray-600 whitespace-pre-line">{{ $task->description }}</p>
                                        @endif

                                        @if ($task->due_date)
                                            <p class="mt-1 text-sm">
                                                <span data-task-due data-past-due="{{ $isPastDue ? '1' : '0' }}"
                                                      class="{{ $isOverdue ? 'text-red-600 font-medium' : 'text-gray-500' }}">
                                                    {{ __('Due :date', ['date' => $task->due_date->format('M j, Y')]) }}
                                                </span>
                                            </p>
                                        @endif

                                        <p data-task-status-error class="mt-1 hidden text-sm text-red-600" role="alert"></p>
                                    </div>

                                    <div class="flex shrink-0 items-center gap-3">
                                        <label for="task-status-{{ $task->id }}" class="sr-only">{{ __('Status') }}</label>
                                        <select id="task-status-{{ $task->id }}"
                                                data-task-status
                                                data-url="{{ route('tasks.status', $task) }}"
                                                data-previous="{{ $task->status->value }}"
                                                class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                            @foreach ($statuses as $case)
                                                <option value="{{ $case->value }}" @selected($task->status->value === $case->value)>{{ $case->label() }}</option>
                                            @endforeach
                                        </select>

                                        <a href="{{ route('tasks.edit', $task) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">{{ __('Edit') }}</a>

                                        <form method="POST" action="{{ route('tasks.destroy', $task) }}" onsubmit="return confirm('{{ __('Delete this task?') }}')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-800">{{ __('Delete') }}</button>
                                        </form>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
