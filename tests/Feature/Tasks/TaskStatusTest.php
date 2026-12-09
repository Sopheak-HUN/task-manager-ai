<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('a JSON request updates the status and returns the task resource', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->todo()->create(['priority' => 'high', 'due_date' => '2027-06-01']);

    $this->actingAs($user)
        ->patchJson(route('tasks.status', $task), ['status' => 'done'])
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'id', 'project_id', 'title', 'description', 'status', 'priority', 'due_date', 'created_at', 'updated_at',
        ]])
        ->assertJsonPath('data.id', $task->id)
        ->assertJsonPath('data.project_id', $project->id)
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.priority', 'high')
        ->assertJsonPath('data.due_date', '2027-06-01');

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'done']);
});

test('only the status changes', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->todo()->create(['title' => 'Keep me']);

    $this->actingAs($user)
        ->patchJson(route('tasks.status', $task), ['status' => 'in_progress', 'title' => 'Changed'])
        ->assertOk();

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress', 'title' => 'Keep me']);
});

test('a non-JSON request redirects back with a flash message', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->todo()->create();
    $back = route('projects.show', ['project' => $project, 'status' => 'todo']);

    $this->actingAs($user)
        ->from($back)
        ->patch(route('tasks.status', $task), ['status' => 'in_progress'])
        ->assertRedirect($back)
        ->assertSessionHas('status', 'Task updated.');

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress']);
});

test('an invalid status is rejected with 422', function (?string $status) {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($project)->todo()->create();

    $this->actingAs($user)
        ->patchJson(route('tasks.status', $task), ['status' => $status])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
})->with([
    'unknown value' => ['archived'],
    'label instead of value' => ['Done'],
    'missing' => [null],
]);

test('another user\'s task is forbidden', function () {
    $task = Task::factory()->todo()->create();

    $this->actingAs(User::factory()->create())
        ->patchJson(route('tasks.status', $task), ['status' => 'done'])
        ->assertForbidden();

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
});

test('guests cannot change a status', function () {
    $task = Task::factory()->todo()->create();

    $this->patchJson(route('tasks.status', $task), ['status' => 'done'])->assertUnauthorized();

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
});
