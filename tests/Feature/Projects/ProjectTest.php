<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

describe('guests', function () {
    test('are redirected to login from every project page', function (string $method, string $route, bool $needsProject) {
        $url = $needsProject ? route($route, Project::factory()->create()) : route($route);

        $this->call($method, $url)->assertRedirect(route('login'));
    })->with([
        'index' => ['GET', 'projects.index', false],
        'create' => ['GET', 'projects.create', false],
        'store' => ['POST', 'projects.store', false],
        'show' => ['GET', 'projects.show', true],
        'edit' => ['GET', 'projects.edit', true],
        'update' => ['PUT', 'projects.update', true],
        'destroy' => ['DELETE', 'projects.destroy', true],
    ]);

    test('cannot create a project', function () {
        $this->post(route('projects.store'), ['name' => 'Sneaky']);

        $this->assertDatabaseMissing('projects', ['name' => 'Sneaky']);
    });
});

describe('index', function () {
    test('lists only the signed-in user\'s projects, newest first', function () {
        $user = User::factory()->create();
        $older = Project::factory()->for($user)->create(['created_at' => now()->subDays(2)]);
        $newer = Project::factory()->for($user)->create(['created_at' => now()->subDay()]);
        $foreign = Project::factory()->create(['name' => 'Someone Else Project']);

        $this->actingAs($user)
            ->get(route('projects.index'))
            ->assertOk()
            ->assertViewIs('projects.index')
            ->assertViewHas('projects', function ($projects) use ($older, $newer) {
                return collect($projects->items())->pluck('id')->all() === [$newer->id, $older->id];
            })
            ->assertSee($newer->name)
            ->assertDontSee('Someone Else Project');
    });

    test('provides task and completed task counts per project', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        Task::factory()->for($project)->done()->count(2)->create();
        Task::factory()->for($project)->todo()->create();
        Task::factory()->for($project)->inProgress()->create();
        $empty = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('projects.index'))
            ->assertOk()
            ->assertViewHas('projects', function ($projects) use ($project, $empty) {
                $byId = collect($projects->items())->keyBy('id');

                return (int) $byId[$project->id]->tasks_count === 4
                    && (int) $byId[$project->id]->completed_tasks_count === 2
                    && (int) $byId[$empty->id]->tasks_count === 0
                    && (int) $byId[$empty->id]->completed_tasks_count === 0;
            });
    });

    test('paginates ten projects per page', function () {
        $user = User::factory()->create();
        Project::factory()->for($user)->count(11)->create();

        $this->actingAs($user)
            ->get(route('projects.index'))
            ->assertViewHas('projects', fn ($projects) => count($projects->items()) === 10 && $projects->total() === 11);
    });
});

describe('create and store', function () {
    test('create form renders', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('projects.create'))
            ->assertOk()
            ->assertViewIs('projects.create');
    });

    test('a project is created for the signed-in user and redirects to it', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Website relaunch',
            'description' => 'Q3 launch',
        ]);

        $project = Project::where('name', 'Website relaunch')->firstOrFail();
        expect($project->user_id)->toBe($user->id)
            ->and($project->description)->toBe('Q3 launch');
        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('status', 'Project created.');
    });

    test('a user_id sent in the request is ignored', function () {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Planted project',
            'user_id' => $victim->id,
        ]);

        $this->assertDatabaseHas('projects', ['name' => 'Planted project', 'user_id' => $user->id]);
        $this->assertDatabaseMissing('projects', ['name' => 'Planted project', 'user_id' => $victim->id]);
    });

    test('rejects invalid input', function (array $payload, string $field) {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('projects.create'))
            ->post(route('projects.store'), $payload)
            ->assertRedirect(route('projects.create'))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('projects', 0);
    })->with([
        'missing name' => [['description' => 'No name'], 'name'],
        'empty name' => [['name' => ''], 'name'],
        'name over 255 characters' => [['name' => str_repeat('a', 256)], 'name'],
        'description over 5000 characters' => [['name' => 'Ok', 'description' => str_repeat('a', 5001)], 'description'],
    ]);

    test('accepts a name of exactly 255 characters', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('projects.store'), ['name' => str_repeat('a', 255)])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('projects', ['name' => str_repeat('a', 255)]);
    });
});

describe('show, edit, update and destroy', function () {
    test('owner can view their project with its tasks', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $task = Task::factory()->for($project)->create(['title' => 'Write the brief']);

        $this->actingAs($user)
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertViewIs('projects.show')
            ->assertViewHas('project', fn ($p) => $p->is($project))
            ->assertViewHas('tasks', fn ($tasks) => $tasks->pluck('id')->all() === [$task->id])
            ->assertViewHas('status', null)
            ->assertSee('Write the brief');
    });

    test('owner can open the edit form', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('projects.edit', $project))
            ->assertOk()
            ->assertViewIs('projects.edit')
            ->assertViewHas('project', fn ($p) => $p->is($project));
    });

    test('owner can update their project', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)
            ->put(route('projects.update', $project), ['name' => 'Renamed', 'description' => null])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('status', 'Project updated.');

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Renamed', 'user_id' => $user->id]);
    });

    test('update validates the name', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create(['name' => 'Original']);

        $this->actingAs($user)
            ->put(route('projects.update', $project), ['name' => str_repeat('a', 256)])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Original']);
    });

    test('update cannot move the project to another user', function () {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $project = Project::factory()->for($user)->create();

        $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => 'Still mine',
            'user_id' => $other->id,
        ]);

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'user_id' => $user->id]);
    });

    test('owner can delete their project and its tasks are deleted with it', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $tasks = Task::factory()->for($project)->count(3)->create();
        $otherTask = Task::factory()->create();

        $this->actingAs($user)
            ->delete(route('projects.destroy', $project))
            ->assertRedirect(route('projects.index'))
            ->assertSessionHas('status', 'Project deleted.');

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $tasks->each(fn ($task) => $this->assertDatabaseMissing('tasks', ['id' => $task->id]));
        $this->assertDatabaseHas('tasks', ['id' => $otherTask->id]);
    });

    test('another user\'s project is forbidden', function (string $method, string $route, array $payload) {
        $project = Project::factory()->create(['name' => 'Private']);

        $this->actingAs(User::factory()->create())
            ->call($method, route($route, $project), $payload)
            ->assertForbidden();

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Private']);
    })->with([
        'show' => ['GET', 'projects.show', []],
        'edit' => ['GET', 'projects.edit', []],
        'update' => ['PUT', 'projects.update', ['name' => 'Hijacked']],
        'destroy' => ['DELETE', 'projects.destroy', []],
    ]);
});

describe('show page filtering and ordering', function () {
    test('?status=done shows only done tasks', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $done = Task::factory()->for($project)->done()->create(['title' => 'Finished alpha']);
        Task::factory()->for($project)->todo()->create(['title' => 'Pending bravo']);
        Task::factory()->for($project)->inProgress()->create(['title' => 'Ongoing charlie']);

        $this->actingAs($user)
            ->get(route('projects.show', ['project' => $project, 'status' => 'done']))
            ->assertOk()
            ->assertViewHas('tasks', fn ($tasks) => $tasks->pluck('id')->all() === [$done->id])
            ->assertViewHas('status', 'done')
            ->assertSee('Finished alpha')
            ->assertDontSee('Pending bravo')
            ->assertDontSee('Ongoing charlie');
    });

    test('an invalid status filter is ignored and shows all tasks', function (mixed $filter) {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $tasks = collect([
            Task::factory()->for($project)->done()->create(['due_date' => null]),
            Task::factory()->for($project)->todo()->create(['due_date' => null]),
            Task::factory()->for($project)->inProgress()->create(['due_date' => null]),
        ]);

        $this->actingAs($user)
            ->get(route('projects.show', ['project' => $project, 'status' => $filter]))
            ->assertOk()
            ->assertViewHas('tasks', fn ($shown) => $shown->pluck('id')->sort()->values()->all() === $tasks->pluck('id')->sort()->values()->all());
    })->with([
        'unknown value' => ['bogus'],
        'array' => [['done']],
    ]);

    test('tasks are ordered by due date with undated tasks last, then by id', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $undatedFirst = Task::factory()->for($project)->todo()->create(['due_date' => null]);
        $march = Task::factory()->for($project)->todo()->create(['due_date' => '2027-03-10']);
        $undatedSecond = Task::factory()->for($project)->todo()->create(['due_date' => null]);
        $january = Task::factory()->for($project)->todo()->create(['due_date' => '2027-01-05']);
        $february = Task::factory()->for($project)->todo()->create(['due_date' => '2027-02-20']);

        $this->actingAs($user)
            ->get(route('projects.show', $project))
            ->assertViewHas('tasks', fn ($tasks) => $tasks->pluck('id')->all() === [
                $january->id,
                $february->id,
                $march->id,
                $undatedFirst->id,
                $undatedSecond->id,
            ]);
    });

    test('does not include tasks from other projects', function () {
        $user = User::factory()->create();
        $project = Project::factory()->for($user)->create();
        $sibling = Project::factory()->for($user)->create();
        Task::factory()->for($sibling)->create(['title' => 'Belongs elsewhere']);

        $this->actingAs($user)
            ->get(route('projects.show', $project))
            ->assertViewHas('tasks', fn ($tasks) => $tasks->isEmpty())
            ->assertDontSee('Belongs elsewhere');
    });
});
