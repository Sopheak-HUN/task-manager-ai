<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Casts and factory states need the app container and a database.
uses(TestCase::class, RefreshDatabase::class);

test('status and priority are cast to enums and due_date to a date', function () {
    $task = Task::factory()->create([
        'status' => 'in_progress',
        'priority' => 'low',
        'due_date' => '2027-05-17',
    ])->fresh();

    expect($task->status)->toBe(TaskStatus::InProgress)
        ->and($task->priority)->toBe(TaskPriority::Low)
        ->and($task->due_date)->toBeInstanceOf(CarbonInterface::class)
        ->and($task->due_date->format('Y-m-d H:i:s'))->toBe('2027-05-17 00:00:00');
});

test('enum instances can be assigned and are stored as their values', function () {
    $task = Task::factory()->create(['status' => TaskStatus::Done, 'priority' => TaskPriority::High]);

    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'done', 'priority' => 'high']);
});

test('a task created without status or priority defaults to todo and medium', function () {
    $project = Project::factory()->create();

    $task = $project->tasks()->create(['title' => 'Defaults'])->fresh();

    expect($task->status)->toBe(TaskStatus::Todo)
        ->and($task->priority)->toBe(TaskPriority::Medium)
        ->and($task->due_date)->toBeNull();
});

test('factory status states set the matching status', function () {
    expect(Task::factory()->todo()->create()->fresh()->status)->toBe(TaskStatus::Todo)
        ->and(Task::factory()->inProgress()->create()->fresh()->status)->toBe(TaskStatus::InProgress)
        ->and(Task::factory()->done()->create()->fresh()->status)->toBe(TaskStatus::Done);
});

test('factory overdue state yields a past due date and an unfinished task', function () {
    Task::factory()->overdue()->count(10)->create()->each(function (Task $task) {
        $task->refresh();

        expect($task->due_date)->not->toBeNull()
            ->and($task->due_date->isBefore(today()))->toBeTrue()
            ->and($task->status)->not->toBe(TaskStatus::Done);
    });
});

test('factories create their parents and relationships connect them', function () {
    $task = Task::factory()->create();

    expect($task->project)->toBeInstanceOf(Project::class)
        ->and($task->project->user)->toBeInstanceOf(User::class)
        ->and($task->project->tasks->pluck('id')->all())->toBe([$task->id])
        ->and($task->project->user->projects->pluck('id')->all())->toBe([$task->project->id]);
});

test('user_id and project_id are not mass assignable', function () {
    expect((new Project)->isFillable('user_id'))->toBeFalse()
        ->and((new Task)->isFillable('project_id'))->toBeFalse();
});
