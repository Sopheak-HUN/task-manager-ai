<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Edit task in :project', ['project' => $task->project->name]) }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="POST" action="{{ route('tasks.update', $task) }}" class="max-w-xl space-y-6">
                    @csrf
                    @method('PUT')

                    @include('tasks._form', ['task' => $task])

                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save') }}</x-primary-button>
                        <x-secondary-link :href="route('projects.show', $task->project)">{{ __('Cancel') }}</x-secondary-link>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
