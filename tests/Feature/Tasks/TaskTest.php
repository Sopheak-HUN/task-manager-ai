<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

function validTaskPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Draft the release notes',
        'description' => 'Cover every change',
        'status' => 'in_progress',
        'priority' => 'high',
        'due_date' => '2027-04-15',
    ], $overrides);
}

describe('guests', function () {
    test('are redirected to login from every task page', function (string $method, string $route, string $model) {
        $target = $model === 'project' ? Project::factory()->create() : Task::factory()->create();

        $this->call($method, route($route, $target), validTaskPayload())->assertRedirect(route('login'));
    })->with([
        'create' => ['GET', 'projects.tasks.create', 'project'],
        'store' => ['POST', 'projects.tasks.store', 'project'],
        'edit' => ['GET', 'tasks.edit', 'task'],
        'update' => ['PUT', 'tasks.update', 'task'],
        'destroy' => ['DELETE', 'tasks.destroy', 'task'],
    ]);
});

describe('create and store', function () {
    test('create form renders for the owner with statuses and priorities', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('projects.tasks.create', $project))
            ->assertOk()
            ->assertViewIs('tasks.create')
            ->assertViewHas('project', fn ($p) => $p->is($project))
            ->assertViewHas('statuses', TaskStatus::cases())
            ->assertViewHas('priorities', TaskPriority::cases());
    });

    test('a task is stored under the owner\'s project', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->post(route('projects.tasks.store', $project), validTaskPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('status', 'Task created.');

        $this->assertDatabaseHas('tasks', [
            'project_id' => $project->id,
            'title' => 'Draft the release notes',
            'description' => 'Cover every change',
            'status' => 'in_progress',
            'priority' => 'high',
        ]);
        expect(Task::where('title', 'Draft the release notes')->firstOrFail()->due_date->format('Y-m-d'))
            ->toBe('2027-04-15');
    });

    test('description and due date are optional', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->post(route('projects.tasks.store', $project), validTaskPayload(['description' => null, 'due_date' => null]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tasks', ['project_id' => $project->id, 'description' => null, 'due_date' => null]);
    });

    test('a project_id in the request body is ignored when storing', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $foreign = Project::factory()->create();

        $this->actingAs($user)
            ->post(route('projects.tasks.store', $project), validTaskPayload(['project_id' => $foreign->id]));

        $this->assertDatabaseHas('tasks', ['title' => 'Draft the release notes', 'project_id' => $project->id]);
        $this->assertDatabaseMissing('tasks', ['project_id' => $foreign->id]);
    });

    test('creating a task in another user\'s project is forbidden', function () {
        $project = Project::factory()->create();
        $intruder = User::factory()->create();

        $this->actingAs($intruder)
            ->get(route('projects.tasks.create', $project))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->post(route('projects.tasks.store', $project), validTaskPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
    });

    test('rejects invalid input', function (array $overrides, string $field) {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->from(route('projects.tasks.create', $project))
            ->post(route('projects.tasks.store', $project), validTaskPayload($overrides))
            ->assertRedirect(route('projects.tasks.create', $project))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('tasks', 0);
    })->with([
        'missing title' => [['title' => null], 'title'],
        'title over 255 characters' => [['title' => str_repeat('a', 256)], 'title'],
        'missing status' => [['status' => null], 'status'],
        'unknown status' => [['status' => 'archived'], 'status'],
        'status label instead of value' => [['status' => 'In progress'], 'status'],
        'missing priority' => [['priority' => null], 'priority'],
        'unknown priority' => [['priority' => 'urgent'], 'priority'],
        'due date in d/m/Y format' => [['due_date' => '15/04/2027'], 'due_date'],
        'due date with time' => [['due_date' => '2027-04-15 10:00:00'], 'due_date'],
        'due date not a date' => [['due_date' => 'tomorrow'], 'due_date'],
        'description over 5000 characters' => [['description' => str_repeat('a', 5001)], 'description'],
    ]);
});

describe('edit, update and destroy', function () {
    test('owner can open the edit form', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $task = Task::factory()->for($project)->create();

        $this->actingAs($user)
            ->get(route('tasks.edit', $task))
            ->assertOk()
            ->assertViewIs('tasks.edit')
            ->assertViewHas('task', fn ($t) => $t->is($task) && $t->relationLoaded('project'))
            ->assertViewHas('statuses', TaskStatus::cases())
            ->assertViewHas('priorities', TaskPriority::cases());
    });

    test('owner can update a task', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $task = Task::factory()->for($project)->todo()->create();

        $this->actingAs($user)
            ->put(route('tasks.update', $task), validTaskPayload(['title' => 'Updated title', 'status' => 'done', 'priority' => 'low']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('status', 'Task updated.');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Updated title',
            'status' => 'done',
            'priority' => 'low',
        ]);
    });

    test('update validates input', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $task = Task::factory()->for($project)->todo()->create();

        $this->actingAs($user)
            ->put(route('tasks.update', $task), validTaskPayload(['status' => 'finished', 'due_date' => '2027-13-45']))
            ->assertSessionHasErrors(['status', 'due_date']);

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
    });

    test('update cannot move a task to another project', function (bool $ownsTarget) {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $target = $ownsTarget ? Project::factory()->for($user)->create() : Project::factory()->create();
        $task = Task::factory()->for($project)->create();

        $this->actingAs($user)
            ->put(route('tasks.update', $task), validTaskPayload(['project_id' => $target->id]))
            ->assertRedirect(route('projects.show', $project));

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'project_id' => $project->id]);
    })->with([
        'to another of my projects' => [true],
        'to someone else\'s project' => [false],
    ]);

    test('owner can delete a task', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $task = Task::factory()->for($project)->create();
        $sibling = Task::factory()->for($project)->create();

        $this->actingAs($user)
            ->delete(route('tasks.destroy', $task))
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('status', 'Task deleted.');

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
        $this->assertDatabaseHas('tasks', ['id' => $sibling->id]);
        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    });

    test('another user\'s task is forbidden', function (string $method, string $route) {
        $task = Task::factory()->todo()->create(['title' => 'Private task']);

        $this->actingAs(User::factory()->create())
            ->call($method, route($route, $task), validTaskPayload(['title' => 'Hijacked']))
            ->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Private task', 'status' => 'todo']);
    })->with([
        'edit' => ['GET', 'tasks.edit'],
        'update' => ['PUT', 'tasks.update'],
        'destroy' => ['DELETE', 'tasks.destroy'],
    ]);
});
