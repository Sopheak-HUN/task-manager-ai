<?php

namespace App\Http\Controllers;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Requests\TaskRequest;
use App\Http\Requests\UpdateTaskStatusRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class TaskController extends Controller
{
    /**
     * Show the form for creating a task in the project.
     */
    public function create(Project $project): View
    {
        Gate::authorize('update', $project);

        return view('tasks.create', [
            'project' => $project,
            'statuses' => TaskStatus::cases(),
            'priorities' => TaskPriority::cases(),
        ]);
    }

    /**
     * Store a new task in the project.
     */
    public function store(TaskRequest $request, Project $project): RedirectResponse
    {
        $project->tasks()->create($request->validated());

        return Redirect::route('projects.show', $project)->with('status', 'Task created.');
    }

    /**
     * Show the form for editing the task.
     */
    public function edit(Task $task): View
    {
        Gate::authorize('update', $task);

        return view('tasks.edit', [
            'task' => $task->load('project'),
            'statuses' => TaskStatus::cases(),
            'priorities' => TaskPriority::cases(),
        ]);
    }

    /**
     * Update the task.
     */
    public function update(TaskRequest $request, Task $task): RedirectResponse
    {
        $task->update($request->validated());

        return Redirect::route('projects.show', $task->project_id)->with('status', 'Task updated.');
    }

    /**
     * Delete the task.
     */
    public function destroy(Task $task): RedirectResponse
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return Redirect::route('projects.show', $task->project_id)->with('status', 'Task deleted.');
    }

    /**
     * Change only the task's status, as JSON for fetch requests or a redirect otherwise.
     */
    public function status(UpdateTaskStatusRequest $request, Task $task): TaskResource|RedirectResponse
    {
        $task->update($request->validated());

        if ($request->expectsJson()) {
            return new TaskResource($task);
        }

        return Redirect::back()->with('status', 'Task updated.');
    }
}
