<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Http\Requests\ProjectRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProjectController extends Controller
{
    /**
     * Display the user's projects.
     */
    public function index(Request $request): View
    {
        $projects = $request->user()->projects()
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
            ])
            ->latest()
            ->paginate(10);

        return view('projects.index', [
            'projects' => $projects,
        ]);
    }

    /**
     * Show the form for creating a project.
     */
    public function create(): View
    {
        return view('projects.create');
    }

    /**
     * Store a new project for the user.
     */
    public function store(ProjectRequest $request): RedirectResponse
    {
        $project = $request->user()->projects()->create($request->validated());

        return Redirect::route('projects.show', $project)->with('status', 'Project created.');
    }

    /**
     * Display the project with its tasks, optionally filtered by status.
     */
    public function show(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);

        $filter = $request->query('status');
        $status = is_string($filter) ? TaskStatus::tryFrom($filter) : null;

        $tasks = $project->tasks()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        return view('projects.show', [
            'project' => $project,
            'tasks' => $tasks,
            'status' => $status?->value,
            'statuses' => TaskStatus::cases(),
        ]);
    }

    /**
     * Show the form for editing the project.
     */
    public function edit(Project $project): View
    {
        Gate::authorize('update', $project);

        return view('projects.edit', [
            'project' => $project,
        ]);
    }

    /**
     * Update the project.
     */
    public function update(ProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($request->validated());

        return Redirect::route('projects.show', $project)->with('status', 'Project updated.');
    }

    /**
     * Delete the project and its tasks.
     */
    public function destroy(Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return Redirect::route('projects.index')->with('status', 'Project deleted.');
    }
}
