# Security review, phase 1: scaffold and contract

Repository: `/home/sopheak/Documents/AI/task-manager`, branch `main`, commit `b1bc470` (scaffold only; no project/task code exists yet).

## Verdict

No Critical or High findings. Nothing in the scaffold blocks the implementation. The contract has authorization gaps that could become IDOR bugs if the backend agent follows the text literally (finding 1). The API has no rate limiting (finding 2). Sail publishes MySQL to every network interface with root reachable from any host (finding 3). Dependency audits are clean, and `.env` is not committed.

## Findings

### 1. Medium: the contract does not name an authorization check for every route
**Where:** `docs/CONTRACT.md`, sections "Authorization", "Web routes", and "JSON API".
**Risk:** The contract only covers `view`/`update`/`delete` on a single model and "create task requires update on project". It does not say:
- that `projects.index` must be scoped to the current user (the API table says "own projects", the web table does not);
- which ability guards `GET /projects/{project}/tasks/create` and `GET /api/projects/{project}/tasks` (a nested list that leaks another user's tasks if nobody authorizes it);
- that `tasks.status` uses `TaskPolicy::update`.

A backend agent that writes `Project::latest()->paginate(10)` or forgets `authorize('view', $project)` on the nested task list creates a direct IDOR.
**Fix:** Add an "Ability" column to both route tables and one rule:
- `projects.index`, `GET /api/projects`: query through `$request->user()->projects()`, never `Project::query()`.
- `projects.show`, `GET /api/projects/{project}`, `GET /api/projects/{project}/tasks`: `view` on the project.
- `projects.edit/update/destroy` and the API equivalents: `update` / `delete` on the project.
- `projects.tasks.create`, `projects.tasks.store`, `POST /api/projects/{project}/tasks`: `update` on the project.
- `tasks.edit`, `tasks.update`, `tasks.status`, `GET/PUT/PATCH/DELETE /api/tasks/{task}`: `view` / `update` / `delete` on the task.
- Every controller action calls `Gate::authorize(...)`, or uses `->can(...)` route middleware, before reading or writing. The base `app/Http/Controllers/Controller.php` has no `AuthorizesRequests` trait, so `$this->authorize()` does not exist unless someone adds the trait.

### 2. Medium: the API has no rate limiting
**Where:** `bootstrap/app.php:14-16` (empty `withMiddleware`), `routes/api.php`. In Laravel 12.76 the `api` group adds `throttle:` only when `throttleApi()` is called (`vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php:495-499`, `$apiLimiter` defaults to null).
**Risk:** Any bearer token holder can call every `/api/*` endpoint without limit: scraping, brute-forcing IDs, or filling the database with `POST` requests.
**Fix (smallest, inside the backend-owned file):** wrap the API routes in `routes/api.php`:
```php
Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    // project and task API routes
});
```
The alternative is `$middleware->throttleApi();` in `bootstrap/app.php`, but then you must also define the named limiter with `RateLimiter::for('api', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));` in `AppServiceProvider::boot()`.

### 3. Medium: Sail publishes MySQL, the app, and Vite on all interfaces, and MySQL root is reachable from any host
**Where:** `compose.yaml:11-13` (app and Vite ports), `compose.yaml:28-29` (`'${FORWARD_DB_PORT:-3306}:3306'`), `compose.yaml:32` (`MYSQL_ROOT_HOST: '%'`), `compose.yaml:36` (`MYSQL_ALLOW_EMPTY_PASSWORD: 1`). The local `.env` sets `DB_PASSWORD` to the well-known Sail default, and the root password is set to that same value.
**Risk:** Docker-published ports bypass host firewalls such as ufw. Anyone on the same network (café or office Wi-Fi) can log in to MySQL as root with a guessable password. They can also reach the debug-enabled app (finding 7) and the Vite dev server.
**Fix:** bind the host side to loopback:
```yaml
        ports:
            - '127.0.0.1:${APP_PORT:-80}:80'
            - '127.0.0.1:${VITE_PORT:-5173}:${VITE_PORT:-5173}'
...
        ports:
            - '127.0.0.1:${FORWARD_DB_PORT:-3306}:3306'
```
Also set a non-default `DB_PASSWORD` in the local `.env`. The contract does not assign `compose.yaml` to any agent, so the tech lead has to make this change.

### 4. Low: Sanctum tokens never expire and have no prefix
**Where:** `config/sanctum.php:53` (`'expiration' => null`), `config/sanctum.php:68` (empty `token_prefix`).
**Risk:** A leaked personal access token works forever. Unprefixed tokens are not caught by GitHub secret scanning.
**Fix:**
```php
'expiration' => env('SANCTUM_EXPIRATION', 60 * 24 * 30),
'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'tm_'),
```
Then schedule `sanctum:prune-expired --hours=24` in `routes/console.php`.

Related contract gap: no route or UI issues tokens, so the API can only be used with tokens created in tinker. If the lead adds a token endpoint, it must be behind `auth` + password confirmation, and it must be throttled.

### 5. Low: registration and password-reset requests are not throttled per IP
**Where:** `routes/auth.php:18` (`POST register`), `routes/auth.php:28` (`POST forgot-password`). Login is already limited to 5 attempts per email+IP (`app/Http/Requests/Auth/LoginRequest.php:68`). The reset broker only throttles per email (`config/auth.php:100`).
**Risk:** One client can create unlimited accounts. It can also trigger reset mails to many addresses, which is mail flooding once `MAIL_MAILER` is a real mailer.
**Fix:** add `->middleware('throttle:6,1')` to both POST routes, the same way `verification.send` already does.

### 6. Low: the `verified` middleware the contract requires does nothing
**Where:** `app/Models/User.php:5` (`MustVerifyEmail` commented out), `app/Models/User.php:12`. `docs/CONTRACT.md`, "Web routes": "All behind `auth` and `verified`".
**Risk:** `EnsureEmailIsVerified` passes any user that does not implement `MustVerifyEmail`, so unverified accounts get full access. The API is not behind `verified` at all, so web and API apply different rules.
**Fix:** If verification is meant to be a gate, uncomment the import and declare `class User extends Authenticatable implements MustVerifyEmail`, then add `verified` to the API group too. If it is not meant to be a gate, remove `verified` from the contract so that tests do not assert behavior that does not exist.

### 7. Low: 403 for non-owners lets a user enumerate which IDs exist; debug settings must not reach production
**Where:** `docs/CONTRACT.md`, "Authorization" ("Denied requests return 403") and "JSON API" ("Not owner: 403. Missing: 404"). `.env.example:4` (`APP_DEBUG=true`), `.env.example:21` (`LOG_LEVEL=debug`), `config/session.php:172` (`secure` unset), `config/session.php:50` (`encrypt` false).
**Risk:** IDs are sequential, so 403 vs 404 tells a signed-in user how many projects and tasks exist across all users. This is minor, but it costs only one line to remove. Separately, if `APP_DEBUG=true` is deployed, the debug page shows stack traces, SQL, and environment values. On HTTPS, a session cookie without `secure` can be sent over plain HTTP.
**Fix:** Optionally, make both policies deny with `Response::denyAsNotFound()` (for example `return $project->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();`), and change the contract to "Not owner: 404". For any deployed environment, set `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`, either in the deployment's environment or in a short production section of the README. Local `.env.example` values can stay as they are.

## Checked and found no problem

- **Secrets:** `.env` is ignored (`.gitignore:3`) and not tracked. `git ls-files` lists only `.env.example`, no commit in history adds `.env`, and no tracked file contains the local `APP_KEY`. `.env.example` has an empty `APP_KEY`.
- **Mass assignment:** the contract keeps `user_id` and `project_id` out of `$fillable` and creates records through relationships. The Task validation rules have no `project_id`, so a task cannot be moved to another project through update, as long as controllers pass `$request->validated()` (see phase 2). `User` `$fillable` is `name`, `email`, `password`, and `$hidden` covers `password` and `remember_token`. Nothing calls `Model::unguard()`.
- **CSRF on `PATCH /tasks/{task}/status`:** it is a web route, so `ValidateCsrfToken` applies. The contract sends `X-CSRF-TOKEN` from the meta tag, and `layouts/app.blade.php:6` renders that tag. `fetch` defaults to `credentials: 'same-origin'`, so the session cookie is sent.
- **Sanctum and the API are token-only:** `statefulApi()` is not called, and the `api` group has no `EncryptCookies` or `StartSession`. Session cookies therefore do not authenticate `/api/*`, and there is no CSRF exposure there. The `stateful` domains list (`config/sanctum.php:21`) is unused in this setup.
- **CORS:** there is no `config/cors.php`, so the framework default applies (`paths` is `api/*` and `sanctum/csrf-cookie`, `supports_credentials` is false). With bearer-token auth this is acceptable.
- **Session cookie:** `http_only` is true, `same_site` is `lax`, and the driver is the database.
- **Dependencies:** `npm audit --omit=dev` and a full `npm audit` both report 0 vulnerabilities. Every npm package is a devDependency, so the `--omit=dev` run covered nothing; the full audit is the meaningful one. `../.amp/in/php /usr/bin/composer audit --locked` ran and reported "No security vulnerability advisories found" (laravel/framework v12.76.0).
- **Existing Blade views:** `rg '\{!!' resources/views` finds no unescaped output.

## Rules the frontend agent must follow to avoid XSS

- Print `name`, `title`, `description`, flash messages, `$status`, and enum labels only with `{{ }}`. Never use `{!! !!}`. For multi-line descriptions, use `{!! nl2br(e($task->description)) !!}`; this is the only acceptable raw output.
- Never put user data inside inline `<script>`, `x-data="..."`, or `onclick` attributes. If Alpine needs data, use `@js($value)` or `{{ Js::from($value) }}`.
- In `resources/js/tasks.js`, update the badge and show errors with `textContent` / `classList`, never `innerHTML` or `insertAdjacentHTML` with response data. Map `status` to CSS classes through a fixed lookup object, not string concatenation into a class or attribute.
- Use `route()` for `data-url`; never build URLs from user input.

## Phase 2 checks to run against the merged implementation

1. **Policy coverage:** run `php artisan route:list --path=projects`, `--path=tasks` and `--path=api`. For every route that takes `{project}` or `{task}`, confirm the controller action calls `Gate::authorize`, or that the route has `can:` middleware, before it reads or writes anything. Confirm that `policy()` resolves `ProjectPolicy`/`TaskPolicy`.
2. **IDOR tests:** with users A and B, have B hit every web and API route on A's project and A's task (show, edit, update, delete, tasks.create, tasks.store, tasks.status, the API nested task list, the API task show, update, and delete). Each request must return 403 (or 404 if finding 7 is adopted), and the database must be unchanged afterwards. Confirm that Pest tests exist for each case.
3. **Cross-project write:** B posts a task to `/projects/{A's project}/tasks` and `/api/projects/{A's project}/tasks`; both must be denied. A sends `PATCH /tasks/{own task}` and `PATCH /api/tasks/{own task}` with `project_id` set to B's project; `project_id` must be unchanged.
4. **Mass assignment:** `grep` controllers for `$request->all()`, `->fill($request`, `forceFill`, `unguard`, and `$guarded = []`. Confirm that `Project` and `Task` have explicit `$fillable` matching the contract.
5. **Index scoping:** `projects.index` and `GET /api/projects` return only the current user's projects. Check the query and run a test with two users.
6. **Status filter injection:** confirm that `?status=` goes through `TaskStatus::tryFrom()` before any query, and that no `whereRaw`/`orderByRaw` interpolates request input (the "due_date nulls last" ordering must be a constant expression).
7. **CSRF:** `PATCH /tasks/{task}/status` without a token returns 419. `bootstrap/app.php` has no `validateCsrfTokens(except: ...)` entry for it. `tasks.js` sends the meta token and does not set `credentials: 'omit'`.
8. **API auth mode:** `/api/*` with only a session cookie returns 401. With a valid bearer token it works. Confirm that `statefulApi()` was not added and that the `web` group was not attached to the API routes.
9. **Rate limiting:** after finding 2 is fixed, the 61st API request in a minute returns 429 with `Retry-After`.
10. **XSS:** create a project and a task whose name, title, and description are `<img src=x onerror=alert(1)>` and `"><script>alert(1)</script>`. Load index, show, and edit, change the status through the select, and trigger a validation error. Nothing may execute. `rg '\{!!|innerHTML|insertAdjacentHTML|x-html' resources` must find nothing except the `nl2br(e(...))` pattern.
11. **Resource output:** `ProjectResource`/`TaskResource` must not leak `user_id`, nested user objects, or emails. The API must never return a bare model.
12. **Error output:** with `APP_DEBUG=false`, a 404, 403, 422 and 500 on `/api/*` return the generic JSON envelope with no stack trace or SQL.
13. **Validation bounds:** reject `description` over 5000 characters, `status`/`priority` outside the enums, and `due_date` not in `Y-m-d`, with 422 on the API and errors on the web forms.
14. **Re-run audits:** run `npm audit` and `composer audit --locked` again after any dependency changes.
15. **Test database:** the PHP wrapper runs tests on SQLite in memory. Run the authorization tests once on MySQL 8.4 through Sail as well, because strict `===` comparisons on `user_id` depend on driver integer types (a mismatch would fail closed, but it would break the tests).

## Assumptions

- This review covers the scaffold and contract only. No project or task code existed at `b1bc470`.
- The app is local/dev today with no production deployment, so findings that apply only to deployment are rated Low.
- The local `DB_PASSWORD` was compared against the public Sail default without printing it. No secret values appear in this report.

# Security review, phase 2: implementation

Reviewed: `git diff main..feat/task-manager` in `/home/sopheak/Documents/AI/task-manager` at `6952946` (working tree clean).

## Verdict

No Critical, High, or Medium findings. Authorization, mass assignment, CSRF, API authentication mode, rate limiting, XSS, and API resource output all hold up when attacked directly (see "Checks that passed"). There are two Low findings. The fixes for phase 1 findings 2, 3 and 5 are present and verified.

## Findings

### 1. Low: an array `?status[]=` crashes the project page and the task list API with a 500, and debug mode then returns the stack trace
**Where:** `app/Http/Controllers/ProjectController.php:59` and `app/Http/Controllers/Api/TaskController.php:26`:
```php
$status = TaskStatus::tryFrom((string) $request->query('status', ''));
```
**Risk:** For `GET /projects/{id}?status[]=done` or `GET /api/projects/{id}/tasks?status[]=done`, `(string)` on an array raises "Array to string conversion". Laravel turns that warning into an exception, so the response is a 500. I reproduced this for both routes. With the current `APP_DEBUG=true`, the JSON 500 includes `exception`, `file`, `line` and `trace`, which exposes absolute server paths. The impact is limited to the user's own projects (authorization runs first), but any signed-in user can produce error noise and see stack traces. `$request->enum()` is not a safe replacement: it passes the array to `tryFrom()`, which throws a `TypeError`.
**Fix (both lines):**
```php
$filter = $request->query('status');
$status = is_string($filter) ? TaskStatus::tryFrom($filter) : null;
```
Add a test case `?status[]=done` that expects 200 with all tasks shown, as the contract says for invalid filters.

### 2. Low: the API 404 body names the internal model class
**Where:** `bootstrap/app.php` (empty `withExceptions`). Verified with `APP_DEBUG=false`: `GET /api/projects/999999` returns `{"message":"No query results for model [App\\Models\\Project] 999999"}`.
**Risk:** The response tells the client the internal class names and confirms the requested ID. This is minor information exposure; there is no data leak.
**Fix:** in `bootstrap/app.php`:
```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) {
        if ($request->is('api/*')) {
            return response()->json(['message' => 'Not found.'], 404);
        }
    });
})
```
This is optional. If phase 1 finding 7 (404 for non-owners) is adopted later, do both together.

Deferred from phase 1 and not repeated here: finding 4 (token expiration and prefix), finding 6 (`verified` does nothing), and finding 7 (403 vs 404, production env settings).

## Checks that passed

I verified these with a scratch Pest file outside the repo (`/home/sopheak/Documents/AI/.amp/in/scratch/`, now deleted), run through `../.amp/in/php vendor/bin/pest <file>` on in-memory SQLite. I also read the code and ran the repository's own suite: `../.amp/in/php artisan test` passed 155 tests with 634 assertions.

1. **Policy coverage:** `artisan route:list` shows 10 web project/task routes and 10 API routes, and `api/user` is gone. Every action that takes `{project}` or `{task}` authorizes before reading or writing:
   - `show`, `edit`, `destroy` and the API `index`/`show`/`destroy` call `Gate::authorize`.
   - `store`, `update` and `status` authorize in their FormRequest: `ProjectRequest.php:14-19`, `TaskRequest.php:19-30` and `UpdateTaskStatusRequest.php:16-21`. A FormRequest's `authorize()` runs before validation, so invalid payloads also get 403, not 422 (tested).
   - `ProjectPolicy` and `TaskPolicy` compare `user_id` to the user's id with `===` in every ability.
2. **IDOR:** user B sent all 22 web and API requests (show, edit, update via PUT and PATCH, delete, tasks.create, tasks.store, tasks.status, the API nested list, the API task show/update/delete) against A's project and task. Every one returned 403. A snapshot of every project and task row was identical before and after.
3. **Cross-project writes:** B cannot create a task in A's project on web or API (403). A sent `project_id` set to B's project in API `PATCH /api/tasks/{id}`, web `PATCH /tasks/{id}` and `PATCH /tasks/{id}/status`, and `project_id` stayed the same. The other fields in the API PATCH were applied, so the request was accepted and only `project_id` was ignored.
4. **Mass assignment:** `Project` `$fillable` is `name`, `description`, and `Task` `$fillable` is `title`, `description`, `status`, `priority`, `due_date`. Every controller passes `$request->validated()`. `rg` finds no `->all()`, `fill($request`, `unguard` or `$guarded` in the new code; the only `forceFill` is Breeze's password reset. Sending `user_id` to `POST`/`PATCH /api/projects` did not move or assign projects to another user (tested).
5. **List scoping:** `ProjectController::index` (web and API) queries `$request->user()->projects()`. Tested with one own project and three foreign ones: the web page shows only the own one, and the API returns only its id.
6. **Status filter and SQL:** the filter goes through `TaskStatus::tryFrom()` and is bound as a parameter. The only raw SQL is the constant `orderByRaw('due_date is null')`. A payload of `done' OR 1=1 --` returns 200 and is ignored. The array input is finding 1.
7. **CSRF:** `bootstrap/app.php` has no `validateCsrfTokens(except: ...)`. With the test-mode bypass of `ValidateCsrfToken` disabled, `PATCH /tasks/{id}/status` without a token returned 419 and the status did not change. With a matching `X-CSRF-TOKEN` header it returned 200. `tasks.js:62-70` sends the meta-tag token and does not set `credentials: 'omit'`.
8. **API authentication mode:** there is no `statefulApi()`, and the `web` group is not attached to `routes/api.php`. After a real `POST /login`, sending only the session cookie to `GET /api/projects` (with guards and the session store reset to simulate a new request) returned 401, and a Sanctum bearer token returned 200.
9. **Rate limiting:** `routes/api.php:8` has `throttle:60,1`. 60 requests to `GET /api/projects` returned 200, and the 61st returned 429 with `Retry-After`. `routes/auth.php` has `throttle:6,1` on `POST register` and `POST forgot-password`, and the 7th request to each returned 429. `compose.yaml` binds all three ports to `127.0.0.1` (read in the diff).
10. **XSS:**
    - I set project and task name, title and description to `<img src=x onerror=alert(1)>"'><script>alert(2)</script>`. On `/projects`, `/projects/{id}`, the project edit page, the task create page and the task edit page, the raw payload never appears and the escaped form does.
    - The payload also stays escaped when reflected through validation errors and old input on project edit and task create (including hostile `status`/`priority`/`due_date` values).
    - `rg '\{!!|innerHTML|insertAdjacentHTML|x-html'` in `resources/views` and `resources/js` finds nothing.
    - The `@php` blocks in the new views only map enum values to fixed class strings.
    - `tasks.js` writes only through `textContent`/`className`, using a fixed class map (`tasks.js:4-8, 22, 31-32`).
    - The inline `onsubmit="return confirm('{{ __('...') }}')"` attributes contain only constant translation strings, no user data.
11. **Resource output:** `GET /api/projects/{id}` returns exactly `id, name, description, tasks_count, created_at, updated_at`. `GET /api/tasks/{id}` returns exactly `id, project_id, title, description, status, priority, due_date, created_at, updated_at`. The status endpoint returns the `TaskResource` with no nested project. The project list does not contain the user's email. No controller returns a bare model.
12. **Error output (`APP_DEBUG=false`):**
    - A forced 500 on an API route returns exactly `{"message":"Server Error"}`.
    - 422 returns only `message` and `errors`.
    - 403 and 404 contain no trace. The 404 message is finding 2.
    - With `APP_DEBUG=true` traces do appear, which is the deferred phase 1 finding 7.
13. **Validation limits:** a description of 5001 characters, `status: archived`, `priority: urgent`, `due_date: 01/02/2030` and an array `title` all return 422 on `POST /api/projects/{id}/tasks`. The repository suite covers the same cases on the web forms (`tests/Feature/Tasks/TaskTest.php`, "rejects invalid input" dataset).
14. **Dependencies:** `composer.json`, `composer.lock`, `package.json` and `package-lock.json` are unchanged from `main`. A rerun of `npm audit` found 0 vulnerabilities, and `composer audit --locked` found no advisories.

## Assumptions and limits

- All scratch tests ran on in-memory SQLite (check 15, the MySQL 8.4 run, stays with the lead).
- Check 8 simulates a fresh request by resetting the guards and the session store inside one test process. The conclusion also rests on reading the code: the `api` group has no `StartSession`/`EncryptCookies` and no `statefulApi()`.
- Check 7 replaces `ValidateCsrfToken` with a subclass whose `runningUnitTests()` returns false. Everything else in the middleware is the framework's own code.
- I edited and committed nothing in the repository (`git status` is clean). The scratch tests were deleted.
