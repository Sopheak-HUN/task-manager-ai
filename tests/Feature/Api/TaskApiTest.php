<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function validApiTaskPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Ship the API',
        'description' => 'Version one',
        'status' => 'todo',
        'priority' => 'high',
        'due_date' => '2027-08-20',
    ], $overrides);
}

test('unauthenticated requests receive 401', function (string $method, string $uri) {
    $task = Task::factory()->todo()->create();
    $uri = str_replace(['{project}', '{task}'], [(string) $task->project_id, (string) $task->id], $uri);

    $this->json($method, $uri, validApiTaskPayload())->assertUnauthorized();

    $this->assertDatabaseCount('tasks', 1);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
})->with([
    'index' => ['GET', '/api/projects/{project}/tasks'],
    'store' => ['POST', '/api/projects/{project}/tasks'],
    'show' => ['GET', '/api/tasks/{task}'],
    'update' => ['PUT', '/api/tasks/{task}'],
    'destroy' => ['DELETE', '/api/tasks/{task}'],
]);

test('index returns the project\'s tasks with pagination', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    Task::factory()->for($project)->count(17)->create();
    Task::factory()->for(Project::factory()->for($user))->count(2)->create();
    Sanctum::actingAs($user);

    $this->getJson("/api/projects/{$project->id}/tasks")
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'project_id', 'title', 'description', 'status', 'priority', 'due_date', 'created_at', 'updated_at']],
            'links',
            'meta' => ['current_page', 'per_page', 'total', 'last_page'],
        ])
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.total', 17)
        ->assertJsonPath('meta.last_page', 2);

    $this->getJson("/api/projects/{$project->id}/tasks?page=2")->assertJsonCount(2, 'data');
});

test('index filters by status', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $done = Task::factory()->for($project)->done()->count(2)->create();
    Task::factory()->for($project)->todo()->create();
    Task::factory()->for($project)->inProgress()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson("/api/projects/{$project->id}/tasks?status=done")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    expect(collect($response->json('data'))->pluck('status')->unique()->all())->toBe(['done'])
        ->and(collect($response->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe($done->pluck('id')->sort()->values()->all());
});

test('store returns 201 with the task resource', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/projects/{$project->id}/tasks", validApiTaskPayload())
        ->assertCreated()
        ->assertJsonPath('data.project_id', $project->id)
        ->assertJsonPath('data.title', 'Ship the API')
        ->assertJsonPath('data.description', 'Version one')
        ->assertJsonPath('data.status', 'todo')
        ->assertJsonPath('data.priority', 'high')
        ->assertJsonPath('data.due_date', '2027-08-20');

    $this->assertDatabaseHas('tasks', [
        'id' => $response->json('data.id'),
        'project_id' => $project->id,
        'title' => 'Ship the API',
    ]);
});

test('store ignores a project_id in the body', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $foreign = Project::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson("/api/projects/{$project->id}/tasks", validApiTaskPayload(['project_id' => $foreign->id]))
        ->assertCreated()
        ->assertJsonPath('data.project_id', $project->id);

    $this->assertDatabaseMissing('tasks', ['project_id' => $foreign->id]);
});

test('store returns 422 with validation errors', function (array $overrides, array $errors) {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $this->postJson("/api/projects/{$project->id}/tasks", validApiTaskPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors'])
        ->assertJsonValidationErrors($errors);

    $this->assertDatabaseCount('tasks', 0);
})->with([
    'missing title' => [['title' => null], ['title']],
    'invalid status and priority' => [['status' => 'blocked', 'priority' => 'critical'], ['status', 'priority']],
    'bad due date format' => [['due_date' => '08/20/2027'], ['due_date']],
]);

test('storing a task in another user\'s project is forbidden', function () {
    $project = Project::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/projects/{$project->id}/tasks", validApiTaskPayload())->assertForbidden();

    $this->assertDatabaseCount('tasks', 0);
});

test('listing tasks of another user\'s project is forbidden', function () {
    $project = Project::factory()->create();
    Task::factory()->for($project)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/projects/{$project->id}/tasks")->assertForbidden();
});

test('show returns the task with a Y-m-d due date', function (?string $dueDate) {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->inProgress()->create(['priority' => 'low', 'due_date' => $dueDate]);
    Sanctum::actingAs($user);

    $this->getJson("/api/tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $task->id)
        ->assertJsonPath('data.project_id', $project->id)
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.priority', 'low')
        ->assertJsonPath('data.due_date', $dueDate);
})->with([
    'with a due date' => ['2027-02-28'],
    'without a due date' => [null],
]);

test('update changes the task but not its project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $otherProject = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->todo()->create();
    Sanctum::actingAs($user);

    $this->putJson("/api/tasks/{$task->id}", validApiTaskPayload([
        'title' => 'Renamed task',
        'status' => 'done',
        'project_id' => $otherProject->id,
    ]))
        ->assertOk()
        ->assertJsonPath('data.title', 'Renamed task')
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.project_id', $project->id);

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Renamed task', 'status' => 'done', 'project_id' => $project->id]);
});

test('update returns 422 with validation errors', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for(Project::factory()->for($user))->todo()->create();
    Sanctum::actingAs($user);

    $this->putJson("/api/tasks/{$task->id}", validApiTaskPayload(['priority' => 'MEDIUM']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['priority']);
});

test('destroy returns 204 and deletes the task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->create();
    Sanctum::actingAs($user);

    $this->deleteJson("/api/tasks/{$task->id}")->assertNoContent();

    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    $this->assertDatabaseHas('projects', ['id' => $project->id]);
});

test('another user\'s task is forbidden', function (string $method) {
    $task = Task::factory()->todo()->create(['title' => 'Private task']);
    Sanctum::actingAs(User::factory()->create());

    $this->json($method, "/api/tasks/{$task->id}", validApiTaskPayload(['title' => 'Hijacked']))->assertForbidden();

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Private task']);
})->with(['GET', 'PUT', 'DELETE']);

test('missing tasks and projects return 404', function (string $method, string $uri) {
    Sanctum::actingAs(User::factory()->create());

    $this->json($method, $uri, validApiTaskPayload())->assertNotFound();
})->with([
    'show task' => ['GET', '/api/tasks/999999'],
    'update task' => ['PUT', '/api/tasks/999999'],
    'delete task' => ['DELETE', '/api/tasks/999999'],
    'list tasks of missing project' => ['GET', '/api/projects/999999/tasks'],
    'store task in missing project' => ['POST', '/api/projects/999999/tasks'],
]);
