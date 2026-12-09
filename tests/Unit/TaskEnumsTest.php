<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;

test('task status has the contract cases, values and labels in order', function () {
    expect(array_map(fn (TaskStatus $s) => [$s->name, $s->value, $s->label()], TaskStatus::cases()))->toBe([
        ['Todo', 'todo', 'To do'],
        ['InProgress', 'in_progress', 'In progress'],
        ['Done', 'done', 'Done'],
    ]);
});

test('task priority has the contract cases, values and labels in order', function () {
    expect(array_map(fn (TaskPriority $p) => [$p->name, $p->value, $p->label()], TaskPriority::cases()))->toBe([
        ['Low', 'low', 'Low'],
        ['Medium', 'medium', 'Medium'],
        ['High', 'high', 'High'],
    ]);
});

test('enums resolve from their stored values and reject unknown ones', function () {
    expect(TaskStatus::from('in_progress'))->toBe(TaskStatus::InProgress)
        ->and(TaskPriority::from('high'))->toBe(TaskPriority::High)
        ->and(TaskStatus::tryFrom('archived'))->toBeNull()
        ->and(TaskPriority::tryFrom('urgent'))->toBeNull();
});
