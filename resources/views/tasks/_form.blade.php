@php
    $task ??= null;
    $selectClasses = 'mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm';
    // Defaults match the database column defaults for new tasks.
    $selectedStatus = old('status', $task?->status->value ?? 'todo');
    $selectedPriority = old('priority', $task?->priority->value ?? 'medium');
@endphp

<div>
    <x-input-label for="title" :value="__('Title')" />
    <x-text-input id="title" name="title" type="text" class="mt-1 block w-full" :value="old('title', $task?->title)" required autofocus maxlength="255" />
    <x-input-error class="mt-2" :messages="$errors->get('title')" />
</div>

<div>
    <x-input-label for="description" :value="__('Description')" />
    <textarea id="description" name="description" rows="4" maxlength="5000" class="{{ $selectClasses }}">{{ old('description', $task?->description) }}</textarea>
    <x-input-error class="mt-2" :messages="$errors->get('description')" />
</div>

<div class="grid gap-6 sm:grid-cols-2">
    <div>
        <x-input-label for="status" :value="__('Status')" />
        <select id="status" name="status" class="{{ $selectClasses }}" required>
            @foreach ($statuses as $case)
                <option value="{{ $case->value }}" @selected($selectedStatus === $case->value)>{{ $case->label() }}</option>
            @endforeach
        </select>
        <x-input-error class="mt-2" :messages="$errors->get('status')" />
    </div>

    <div>
        <x-input-label for="priority" :value="__('Priority')" />
        <select id="priority" name="priority" class="{{ $selectClasses }}" required>
            @foreach ($priorities as $case)
                <option value="{{ $case->value }}" @selected($selectedPriority === $case->value)>{{ $case->label() }}</option>
            @endforeach
        </select>
        <x-input-error class="mt-2" :messages="$errors->get('priority')" />
    </div>
</div>

<div>
    <x-input-label for="due_date" :value="__('Due date')" />
    <x-text-input id="due_date" name="due_date" type="date" class="mt-1 block w-full sm:w-auto" :value="old('due_date', $task?->due_date?->format('Y-m-d'))" />
    <x-input-error class="mt-2" :messages="$errors->get('due_date')" />
</div>
