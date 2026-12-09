# Task Manager Contract

Every agent builds against this file. Change it only through the tech lead.

Each signed-in user owns their own projects. A project has many tasks. Nobody can see or change another user's projects or tasks.

## Data model (Database agent)

`projects`
- `id`
- `user_id` foreign key to `users`, cascade on delete, indexed
- `name` string(255)
- `description` text, nullable
- timestamps

`tasks`
- `id`
- `project_id` foreign key to `projects`, cascade on delete
- `title` string(255)
- `description` text, nullable
- `status` string(20), default `todo`
- `priority` string(10), default `medium`
- `due_date` date, nullable
- timestamps
- composite index `(project_id, status)`; index `due_date`

Enums (string backed, `app/Enums`):
- `App\Enums\TaskStatus`: `Todo = 'todo'`, `InProgress = 'in_progress'`, `Done = 'done'`, with `label(): string` ("To do", "In progress", "Done").
- `App\Enums\TaskPriority`: `Low = 'low'`, `Medium = 'medium'`, `High = 'high'`, with `label(): string` ("Low", "Medium", "High").

Models:
- `App\Models\Project`: fillable `name`, `description`. `user(): BelongsTo`, `tasks(): HasMany`.
- `App\Models\Task`: fillable `title`, `description`, `status`, `priority`, `due_date`. Casts `status` to `TaskStatus`, `priority` to `TaskPriority`, `due_date` to `date`. `project(): BelongsTo`.
- `App\Models\User`: adds `projects(): HasMany`.
- `user_id` and `project_id` are never mass assignable; controllers set them through the relationship (`$user->projects()->create(...)`, `$project->tasks()->create(...)`).

Factories: `ProjectFactory` (creates its user), `TaskFactory` (creates its project; states `todo()`, `inProgress()`, `done()`, `overdue()`). `DatabaseSeeder` creates `test@example.com` / `password` with 3 projects of 5 to 8 tasks each.

## Authorization (Backend agent)

- `App\Policies\ProjectPolicy`: `view`, `update`, `delete` allowed only when `$project->user_id === $user->id`.
- `App\Policies\TaskPolicy`: `view`, `update`, `delete` allowed only when `$task->project->user_id === $user->id`.
- Creating a task in a project requires `update` on that project.
- Denied requests return 403 (web and API).

## Validation (Backend agent)

Form field names equal column names.

- Project: `name` required, string, max 255. `description` nullable, string, max 5000.
- Task: `title` required, string, max 255. `description` nullable, string, max 5000. `status` required, `Rule::enum(TaskStatus::class)`. `priority` required, `Rule::enum(TaskPriority::class)`. `due_date` nullable, `date_format:Y-m-d`.
- Task status update: `status` required, `Rule::enum(TaskStatus::class)`.

## Web routes (Backend agent; views by Frontend agent)

All behind `auth` and `verified` middleware.

| Method | URI | Name | View or result |
|---|---|---|---|
| GET | /projects | projects.index | `projects.index` with `$projects` (paginated 10, newest first, `withCount('tasks')` and `completed_tasks_count` = tasks with status done) |
| GET | /projects/create | projects.create | `projects.create` |
| POST | /projects | projects.store | redirect to `projects.show`, flash `status` "Project created." |
| GET | /projects/{project} | projects.show | `projects.show` with `$project`, `$tasks` (collection, filtered by optional `?status=`, ordered by due_date nulls last then id), `$status` (current filter value string or null), `$statuses` (`TaskStatus::cases()`) |
| GET | /projects/{project}/edit | projects.edit | `projects.edit` with `$project` |
| PUT/PATCH | /projects/{project} | projects.update | redirect to `projects.show`, flash "Project updated." |
| DELETE | /projects/{project} | projects.destroy | redirect to `projects.index`, flash "Project deleted." |
| GET | /projects/{project}/tasks/create | projects.tasks.create | `tasks.create` with `$project`, `$statuses`, `$priorities` (`TaskPriority::cases()`) |
| POST | /projects/{project}/tasks | projects.tasks.store | redirect to `projects.show`, flash "Task created." |
| GET | /tasks/{task}/edit | tasks.edit | `tasks.edit` with `$task` (project loaded), `$statuses`, `$priorities` |
| PUT/PATCH | /tasks/{task} | tasks.update | redirect to `projects.show` of the task's project, flash "Task updated." |
| DELETE | /tasks/{task} | tasks.destroy | redirect to `projects.show`, flash "Task deleted." |
| PATCH | /tasks/{task}/status | tasks.status | JSON `{"data": TaskResource}` when the request expects JSON, otherwise redirect back with flash "Task updated." |

An invalid `?status=` filter value is ignored (shows all tasks).

Flash messages use `session('status')`.

## JSON API (Backend agent)

Prefix `/api`, middleware `auth:sanctum`. Responses use API Resources, so single items are `{"data": {...}}` and lists are `{"data": [...], "links": {...}, "meta": {...}}`.

| Method | URI | Result |
|---|---|---|
| GET | /api/projects | own projects, paginated 15, with `tasks_count` |
| POST | /api/projects | 201 + project |
| GET | /api/projects/{project} | project |
| PUT/PATCH | /api/projects/{project} | project |
| DELETE | /api/projects/{project} | 204 |
| GET | /api/projects/{project}/tasks | tasks, paginated 15, optional `?status=` |
| POST | /api/projects/{project}/tasks | 201 + task |
| GET | /api/tasks/{task} | task |
| PUT/PATCH | /api/tasks/{task} | task |
| DELETE | /api/tasks/{task} | 204 |

Unauthenticated: 401. Not owner: 403. Missing: 404. Validation: 422 with Laravel's standard `{"message", "errors"}`.

`ProjectResource`: `id`, `name`, `description`, `tasks_count` (only when counted), `created_at`, `updated_at` (ISO 8601).

`TaskResource`: `id`, `project_id`, `title`, `description`, `status` (string value), `priority` (string value), `due_date` (`Y-m-d` or null), `created_at`, `updated_at`.

## Frontend behavior (Frontend agent)

- Navigation gets a "Projects" link (desktop and responsive menus).
- Project show page lists tasks with status and priority badges, due date (overdue shown in red when not done), status filter tabs, and edit/delete actions.
- Each task row has a status `<select data-task-status data-url="{{ route('tasks.status', $task) }}">`. `resources/js/tasks.js` sends `PATCH` with `fetch`, headers `Accept: application/json`, `Content-Type: application/json`, `X-CSRF-TOKEN` from the `<meta name="csrf-token">` tag, body `{"status": value}`, then updates the row's badge from the response. On failure it reverts the select and shows an error.
- Delete buttons confirm before submitting.
- Forms show validation errors with Breeze's `<x-input-error>`.

## File ownership

| Agent | Owns |
|---|---|
| Backend | `app/Http/Controllers/ProjectController.php`, `app/Http/Controllers/TaskController.php`, `app/Http/Controllers/Api/**`, `app/Http/Requests/**` (new files), `app/Http/Resources/**`, `app/Policies/**`, `routes/web.php`, `routes/api.php` |
| Frontend | `resources/views/projects/**`, `resources/views/tasks/**`, new files in `resources/views/components/`, `resources/views/layouts/navigation.blade.php`, `resources/js/**` |
| Database | `database/migrations/**` (new files), `database/factories/**`, `database/seeders/**`, `app/Models/**`, `app/Enums/**`, `docs/database.md` |
| QA | `tests/**` |
| Security | read only; writes `docs/security-review.md` |
