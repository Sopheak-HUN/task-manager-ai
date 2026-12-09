# Database: schema and query performance

## Schema

| Table | Columns | Indexes |
|---|---|---|
| `projects` | `id`, `user_id` (FK users, cascade), `name` varchar(255), `description` text null, timestamps | PK `id`; `projects_user_id_index (user_id)` |
| `tasks` | `id`, `project_id` (FK projects, cascade), `title` varchar(255), `description` text null, `status` varchar(20) default `todo`, `priority` varchar(10) default `medium`, `due_date` date null, timestamps | PK `id`; `tasks_project_id_status_index (project_id, status)`; `tasks_due_date_index (due_date)` |

- `status` and `priority` are plain strings validated by `App\Enums\TaskStatus` / `TaskPriority` and cast on the model. No DB `ENUM`: SQLite (tests) and MySQL behave the same, and adding a value needs no migration.
- `tasks.project_id` has no single-column index. The composite index has `project_id` as its leftmost column, so InnoDB uses it for the foreign key and for every `where project_id = ?` lookup. Laravel issues the `ADD CONSTRAINT` before the `ADD INDEX`, so MySQL briefly creates an implicit `tasks_project_id_foreign` index and silently drops it once the composite index exists (same for `projects.user_id`). After migrating on MySQL, `SHOW INDEX FROM tasks` should list only `PRIMARY`, `tasks_project_id_status_index` and `tasks_due_date_index`.
- Deleting a user cascades to projects, which cascades to tasks, all in the database.

## Queries and the index that serves each

**Projects index** (`GET /projects`, 10 per page, newest first, task and completed counts):

```sql
select projects.*,
  (select count(*) from tasks where tasks.project_id = projects.id) as tasks_count,
  (select count(*) from tasks where tasks.project_id = projects.id and status = 'done') as completed_tasks_count
from projects where user_id = ? order by created_at desc limit 10 offset ?;
select count(*) from projects where user_id = ?;   -- paginator total
```

- Outer query: `projects_user_id_index` finds the user's rows; the sort on `created_at` is a filesort over that user's projects only, which is cheap at per-user sizes.
- `tasks_count`: range on `(project_id, status)` using only the leftmost column; index-only (no row lookups).
- `completed_tasks_count`: equality on both columns of `(project_id, status)`; index-only.
- Both subqueries run once per project on the page (10), not per task.

Write it as `withCount(['tasks', 'tasks as completed_tasks_count' => fn ($q) => $q->where('status', TaskStatus::Done)])`.

**API projects list** (`GET /api/projects`, 15 per page, `tasks_count`): same as above without the completed subquery.

**Project show** (`GET /projects/{project}?status=`, all tasks, due_date nulls last, then id):

```sql
select * from tasks where project_id = ? [and status = ?]
order by due_date is null, due_date, id;
```

- `(project_id, status)` serves both the unfiltered (leftmost prefix) and filtered (both columns) form.
- The order is a filesort over one project's tasks. `tasks_due_date_index` cannot help because rows are first narrowed by project, and `due_date is null` is an expression. This is fine while a project has hundreds of tasks.
- Portable form: `->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')`. It works on MySQL and SQLite; avoid `NULLS LAST`, which MySQL does not support.

**API project tasks** (`GET /api/projects/{project}/tasks?status=`, 15 per page): same `where`, plus `limit 15 offset ?` and a `count(*)` for `meta.total`. Both use `(project_id, status)`; the count is index-only.

**Single records** (`/tasks/{task}`, `/projects/{project}`, route model binding): primary key lookups.

**`tasks_due_date_index`** serves cross-project date queries such as "overdue tasks" (`where due_date < curdate() and status <> 'done'`) or a future reminders job. The current pages do not use it.

## N+1 risks

- **`TaskPolicy` reads `$task->project->user_id`.** On a single-task route that is one extra PK query, which is fine. Do not call `authorize`/`@can` per task in a list without eager loading. On the project show page, the tasks are already known to belong to the authorized `$project`. Either skip per-row policy checks or query through `$project->tasks()->chaperone()`, which sets each task's `project` relation to the already-loaded `$project`, so `@can('update', $task)` costs no queries. `$tasks->each->setRelation('project', $project)` does the same thing.
- **`tasks.edit` needs the project loaded.** Use `$task->load('project')` once. That is a single query, not N+1.
- **`TaskResource` collections** must not touch `$this->project`. `project_id` is a column, so no relation is needed.
- **`ProjectResource`** uses `whenCounted('tasks')`; never compute counts with `$project->tasks->count()` or `->tasks()->count()` in a list, which loads or queries per row.
- Catch regressions in development with `Model::preventLazyLoading(! app()->isProduction())` in `AppServiceProvider` (backend's file).

## If data grows

- **Many tasks per project (thousands+):** add `(project_id, due_date, id)` to make the unfiltered show ordering index-ordered, and paginate the web show page. With the status filter, `(project_id, status, due_date, id)` serves filter plus sort. Nulls-last still needs either a filesort or a stored generated column `due_date_is_null` placed in the index before `due_date`.
- **Completed counts become hot:** `(project_id, status)` is already covering for both counts. If the projects page is still slow, denormalize `tasks_count` / `completed_tasks_count` onto `projects`, maintained in model events or observers inside the same transaction.
- **Many projects per user:** replace `projects_user_id_index` with `(user_id, created_at)` so "newest first" is read in index order without a filesort. MySQL will keep using it for the FK.
- **Deep API pages:** switch to `cursorPaginate()` on `id`, because offset pagination scans every skipped row.
- **Global overdue or reminder scans:** `(status, due_date)` or `(due_date, status)` instead of `due_date` alone, depending on which predicate is more selective.
- **Large cascades:** deleting a user with very many tasks is one long transaction. Consider queued chunked deletes before that becomes a problem.
