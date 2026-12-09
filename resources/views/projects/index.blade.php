<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Projects') }}
            </h2>

            <x-primary-link :href="route('projects.create')">{{ __('New project') }}</x-primary-link>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            @if ($projects->isEmpty())
                <div class="bg-white shadow-sm sm:rounded-lg p-10 text-center">
                    <h3 class="text-lg font-medium text-gray-900">{{ __('No projects yet') }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ __('Create your first project to start tracking tasks.') }}</p>
                    <div class="mt-6">
                        <x-primary-link :href="route('projects.create')">{{ __('New project') }}</x-primary-link>
                    </div>
                </div>
            @else
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($projects as $project)
                        @php
                            $total = (int) $project->tasks_count;
                            $completed = (int) $project->completed_tasks_count;
                            $percent = $total > 0 ? (int) round($completed / $total * 100) : 0;
                        @endphp

                        <a href="{{ route('projects.show', $project) }}" class="block bg-white shadow-sm sm:rounded-lg p-6 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                            <h3 class="text-lg font-medium text-gray-900 truncate">{{ $project->name }}</h3>

                            @if (filled($project->description))
                                <p class="mt-1 text-sm text-gray-600">{{ Str::limit($project->description, 120) }}</p>
                            @else
                                <p class="mt-1 text-sm italic text-gray-400">{{ __('No description') }}</p>
                            @endif

                            <div class="mt-4">
                                <div class="flex justify-between text-xs text-gray-500">
                                    <span>{{ trans_choice(':count task|:count tasks', $total, ['count' => $total]) }}</span>
                                    <span>{{ __(':completed completed', ['completed' => $completed]) }}</span>
                                </div>
                                <div class="mt-1 h-2 w-full rounded-full bg-gray-200" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
                                    <div class="h-2 rounded-full bg-indigo-500" style="width: {{ $percent }}%"></div>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>

                <div>
                    {{ $projects->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
