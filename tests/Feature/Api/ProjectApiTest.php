<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('unauthenticated requests receive 401', function (string $method, string $uri) {
    $project = Project::factory()->create();

    $this->json($method, str_replace('{project}', (string) $project->id, $uri), ['name' => 'X'])
        ->assertUnauthorized();

    $this->assertDatabaseHas('projects', ['id' => $project->id]);
    $this->assertDatabaseMissing('projects', ['name' => 'X']);
})->with([
    'index' => ['GET', '/api/projects'],
    'store' => ['POST', '/api/projects'],
    'show' => ['GET', '/api/projects/{project}'],
    'update' => ['PUT', '/api/projects/{project}'],
    'destroy' => ['DELETE', '/api/projects/{project}'],
]);

test('index returns only the user\'s projects with task counts and pagination', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    Task::factory()->for($project)->count(3)->create();
    $foreign = Project::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/projects')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'description', 'tasks_count', 'created_at', 'updated_at']],
            'links',
            'meta' => ['current_page', 'per_page', 'total'],
        ])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $project->id)
        ->assertJsonPath('data.0.tasks_count', 3)
        ->assertJsonPath('meta.total', 1);

    expect(collect($response->json('data'))->pluck('id'))->not->toContain($foreign->id);
});

test('index paginates fifteen projects per page', function () {
    $user = User::factory()->create();
    Project::factory()->for($user)->count(16)->create();
    Project::factory()->count(2)->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/projects')
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.total', 16)
        ->assertJsonPath('meta.last_page', 2);

    $this->getJson('/api/projects?page=2')->assertJsonCount(1, 'data');
});

test('store creates a project for the authenticated user and returns 201', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/projects', [
        'name' => 'Mobile app',
        'description' => 'iOS first',
        'user_id' => $other->id,
    ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'name', 'description', 'created_at', 'updated_at']])
        ->assertJsonPath('data.name', 'Mobile app')
        ->assertJsonPath('data.description', 'iOS first');

    expect($response->json('data.created_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/');
    $this->assertDatabaseHas('projects', [
        'id' => $response->json('data.id'),
        'name' => 'Mobile app',
        'user_id' => $user->id,
    ]);
});

test('store returns 422 with validation errors', function (array $payload, array $errors) {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/projects', $payload)
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors'])
        ->assertJsonValidationErrors($errors);

    $this->assertDatabaseCount('projects', 0);
})->with([
    'missing name' => [[], ['name']],
    'name over 255 characters' => [['name' => str_repeat('a', 256)], ['name']],
    'description over 5000 characters' => [['name' => 'Ok', 'description' => str_repeat('a', 5001)], ['description']],
]);

test('show returns the user\'s project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $this->getJson("/api/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $project->id)
        ->assertJsonPath('data.name', $project->name);
});

test('update changes the user\'s project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $this->putJson("/api/projects/{$project->id}", ['name' => 'Renamed', 'description' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.id', $project->id)
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonPath('data.description', 'New');

    $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Renamed', 'user_id' => $user->id]);
});

test('update returns 422 for an invalid name', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create(['name' => 'Original']);
    Sanctum::actingAs($user);

    $this->putJson("/api/projects/{$project->id}", ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Original']);
});

test('destroy returns 204 and deletes the project with its tasks', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->create();
    Sanctum::actingAs($user);

    $this->deleteJson("/api/projects/{$project->id}")->assertNoContent();

    $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
});

test('another user\'s project is forbidden', function (string $method) {
    $project = Project::factory()->create(['name' => 'Private']);
    Sanctum::actingAs(User::factory()->create());

    $this->json($method, "/api/projects/{$project->id}", ['name' => 'Hijacked'])->assertForbidden();

    $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Private']);
})->with(['GET', 'PUT', 'DELETE']);

test('a missing project returns 404', function (string $method) {
    Sanctum::actingAs(User::factory()->create());

    $this->json($method, '/api/projects/999999', ['name' => 'Ghost'])->assertNotFound();
})->with(['GET', 'PUT', 'DELETE']);

test('the api rejects more than sixty requests a minute', function () {
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 60) as $_) {
        $this->getJson('/api/projects')->assertOk();
    }

    $this->getJson('/api/projects')->assertTooManyRequests();
});
