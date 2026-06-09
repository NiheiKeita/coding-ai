# Hermes v2 MVP — Implementation Plan

> **実装ステータス**
> - ✅ **Phase 1**（チャット → 判断役による分解 → タスク生成 → UI）: 実装済み・実機確認済み
> - 🚧 **Phase 2**（準備/実装コンテナ・ローカル git・clone/branch/install・claude 修正・commit・pr.md・commit 検証）: 実装中
> - ⬜ **Phase 3**（push・GitHub API で PR 作成・ウォッチページ・タイムアウト）: 未着手
>
> 本書は計画時点（Phase 1 着手前）に作成したもの。最新の使い方は [README](../README.md) を参照。

## Context

`/Users/niheikeita/develop/coding-ai` is an empty git repo (only `.gitattributes` + `.serena`, one commit). We are building **Hermes** from scratch: a system where a user sends a development request via chat, Hermes decomposes it into per-repository tasks using a disposable Claude Code "Planner" container, then (later phases) prepares disposable workspaces, runs Claude Code to edit/test/commit, and creates GitHub PRs — all while keeping company-asset tokens (GitHub/composer/npm) out of the AI containers.

**This document plans Phase 1 in detail and outlines Phases 2 & 3.** Delivery is vertical-slice phased (confirmed with user). Phase 1 proves the core loop: **chat message in → planner decomposes → Task rows created → visible in the UI**, with the execution pipeline wired but inert.

**Confirmed decisions:** Frontend = Laravel + Inertia + React · Queue = Laravel database driver + concurrency cap · Docker = custom prebuilt images · Scope = phased.

Dev machine is macOS (PHP 8.4.2, Composer 2.8.1, Node 20, Docker 25, `~/.claude` present and authenticated). Production target is WSL — keep everything portable.

---

## Phase 1 scope

In: project scaffold, DB schema + models + enums, repositories CRUD/seed, chat (conversations/messages), Planner container + decomposition into `Task` rows, async planner job, basic Inertia/React chat UI showing the decomposition, and an **inert** `ProcessTaskJob` behind a feature flag.

Out (Phases 2/3): prepare/coder containers, local git clone/branch/install, push, PR creation, watch page, retries/timeouts.

---

## 1. Scaffold Laravel 12 + Inertia/React into the existing repo

`laravel new` refuses a non-empty dir, so scaffold in a temp sibling and move in, preserving `.git`:

```bash
composer global require laravel/installer
cd /Users/niheikeita/develop
laravel new hermes-scaffold --react --no-interaction      # Inertia 2 + React 19 + TS + Tailwind4 + shadcn
rsync -a --exclude='.git' --exclude='.gitattributes' \
  /Users/niheikeita/develop/hermes-scaffold/ /Users/niheikeita/develop/coding-ai/
# then: merge .gitignore, rm -rf hermes-scaffold, npm install, php artisan key:generate
```

- DB for Phase 1: **SQLite** (`DB_CONNECTION=sqlite`, `database/database.sqlite`) — simplest, portable. Plan to move `QUEUE_CONNECTION=database` onto MySQL/Postgres at the Phase 1→2 boundary for reliable row-locking under concurrency.
- `.gitignore`: keep starter-kit entries; add `/.serena`, `/storage/app/repos`, `/storage/app/work`.
- Keep the built-in auth scaffolding; disable public registration (internal single-user tool, gate routes behind `auth`).

## 2. Directory / namespace layout (`App\`)

```
app/Enums/            TaskStatus.php (Queued|Running|Completed|Failed), MessageRole.php (User|Hermes|System)
app/Models/           Conversation, Message, Repository, Task, TaskLog
app/Services/Docker/  DockerRunner.php, DockerRunSpec.php, ContainerResult.php
app/Services/Planner/ PlannerService.php, PlannerPromptBuilder.php, PlannedTask.php (DTO)
app/Jobs/             RunPlannerJob.php, ProcessTaskJob.php (inert in Phase 1)
app/Http/Controllers/ ChatController, ConversationController, RepositoryController, TaskController
app/Http/Requests/    SendMessageRequest.php
app/Support/          TaskStateMachine.php
resources/js/pages/   Chat/Index.tsx, Repositories/Index.tsx
docker/               base/Dockerfile, planner/Dockerfile (+ prepare/, coder/ stubs)
config/hermes.php     image tags, max_concurrent_tasks, execute_tasks flag, default_repository
```

- `TaskStatus`/`MessageRole` are PHP backed string enums, cast on models. `TaskStatus` gets `isTerminal()`, `label()`, `color()`.
- All status transitions go through `App\Support\TaskStateMachine::transition()`.

## 3. Migrations & schema (PHP enums, indexes)

- **conversations**: `id`, `title` (nullable), `timestamps`.
- **messages**: `id`, `conversation_id` (FK cascade), `role` (enum), `content` (text), `timestamps`. Index `(conversation_id, created_at)`.
- **repositories**: `id`, `name` (unique), `git_url`, `default_branch` (default `main`), `description` (text nullable), `timestamps`.
- **tasks**: `id`, `conversation_id` (FK), `repository_id` (FK, **nullable** — supports single-task fallback), `batch_id` (uuid, indexed), `title`, `status` (enum, default `queued`), `prompt` (text — effective coder prompt, mutated on retry), `branch_name`, `container_id`, `pr_number`, `pr_url`, `error_message` (text), `retry_count` (tinyint default 0), `started_at`, `completed_at`, `timestamps`. Index `(status)`, `(batch_id)`.
- **task_logs**: `id`, `task_id` (FK cascade), `stream` (enum stdout|stderr|system), `content` (text), `created_at`. Index `(task_id, created_at)`.
- Keep Laravel's default `jobs`/`failed_jobs`/`cache` migrations (needed for DB queue + cache-based concurrency lock).
- `RepositorySeeder` seeds a few repos (name/description/git_url) so the planner has targets.

## 4. DockerRunner — launching containers from PHP

Use the **Laravel `Process` facade** (array-form command = no shell injection; supports streaming output closures, timeouts, `Process::fake()` for tests).

- `DockerRunSpec` value object: image, name, mounts (`{host, container, ro}`), env, network, memory/cpu limits, timeout, command args.
- `runSync(spec): ContainerResult` — foreground; buffers stdout/stderr (Planner: stdout IS the result, also teed to logs).
- `runStreaming(spec, onOutput)` — detached `-d` + `docker logs -f`; persists chunks to `task_logs` (Phase 2/3 long runs).
- `kill(containerId)` — `docker rm -f` for timeout enforcement (Phase 3).
- **Pass prompts via a mounted `:ro` input file, not env/shell** (avoids escaping/length limits).

**Planner `docker run` shape (the key security control):**
```
docker run --rm --name hermes-planner-{batchId}
  --network none                         # NO network — cannot reach GitHub or anything
  -v {hostInputDir}:/input:ro            # prompt.txt
  -v {HOME}/.claude:/root/.claude:ro     # subscription auth, READ-ONLY
  --memory 2g --cpus 2
  hermes/planner:latest
# entrypoint: claude -p "$(cat /input/prompt.txt)" --dangerously-skip-permissions
```
`--network none` + `:ro` auth mount + no tokens are the enforced security invariants. **Add a test asserting the Planner spec has `network=none` and the `~/.claude` mount is `ro`** (security regression guard).

## 5. Planner integration & decomposition flow

`ChatController::store(SendMessageRequest)`:
1. Persist user `Message`.
2. Dispatch `RunPlannerJob` (async, so POST returns fast; UI polls). Return Inertia response.

`RunPlannerJob` → `PlannerService::plan(Conversation, request)`:
1. `PlannerPromptBuilder`: preamble ("decompose into independent tasks, one per repo; output ONLY a JSON array") + available repos (`name` + `description` + `default_branch`) + last K conversation messages + the request + output contract `[{"repository","title","prompt"}]`.
2. Write prompt to a temp `:ro` input dir under `storage/app`; `DockerRunner::runSync()` the Planner spec.
3. Parse stdout defensively: `json_decode` trimmed → on failure, regex-extract first balanced `[...]` → retry.
4. Validate each element (`repository`/`title`/`prompt`); map `repository` to a `Repository` (case-insensitive name match). Create `Task` rows: `status=queued`, shared `batch_id` (UUID), `prompt` = element prompt.
5. **Fallback** (parse failure / no valid elements): create ONE task wrapping the whole request, targeting `config('hermes.default_repository')` if set else `repository_id=null`.
6. Create a `hermes`-role `Message` summarizing the decomposition.

## 6. Inert execution pipeline + concurrency design (built now, active in Phase 2)

- `ProcessTaskJob` exists but is gated by `config('hermes.execute_tasks')` (false in Phase 1) — Phase 1 only creates `QUEUED` rows.
- Concurrency cap design (documented, wired in Phase 2): job middleware using **`Cache::funnel()->limit(config('hermes.max_concurrent_tasks', 2))`** on the file/DB cache driver (portable to WSL, survives multiple workers) + **`WithoutOverlapping(repository_id)`** so two tasks never mutate the same repo. Dedicated `tasks` queue, workers at `--tries=1` (retries handled manually via `retry_count`, appending error log to `prompt`).

## 7. Dockerfiles (prebuilt)

- `docker/base/Dockerfile` → `hermes/base`: slim Node 20 + git + Claude Code CLI (`npm i -g @anthropic-ai/claude-code`, invoked as `claude`). Pin user/`$HOME` so the `~/.claude` mount target is consistent.
- `docker/planner/Dockerfile` → `hermes/planner`: extends base; entrypoint reads `/input/prompt.txt`, runs claude, prints JSON. `--network none`.
- `prepare`/`coder` Dockerfiles: stub in Phase 1, built out in Phase 2.
- `docker/build.sh` builds base then images. Image tags read from `config/hermes.php`. **Verify the exact `claude` CLI package/version at build time.**

---

## Phases 2 & 3 (outline)

**Phase 2 — local execution:** flip `execute_tasks=true`; flesh out `ProcessTaskJob` (Prepare → Code → verify-commit). `ReferenceRepoManager` maintains `/repos/{name}` (`git pull`), Prepare container (tokens + network) does `git clone --local` → `/tmp/work-{taskId}` mounted `/work`, branch `feature/hermes-{taskId}`, composer/npm install. Coder container (`--network none`, `~/.claude:ro`, NO tokens) edits, reads each repo's `AGENTS.md` for test/lint, commits, writes `/work/.hermes/pr.md`. Worker verifies a commit exists. Concurrency middleware + manual retry active. Move queue/cache onto MySQL/Postgres.

**Phase 3 — push, PR, watch, resilience:** `GitHubService` (host, token-holding) pushes branch + creates PR from `pr.md`, stores `pr_number`/`pr_url`. Watch page (`WatchController` + `Watch/Show.tsx`, ~5s polling) shows live task status + streamed `task_logs`. Worker-side timeouts → `DockerRunner::kill()`. Retry (max 2, error log appended to prompt). Supervisor config for WSL workers.

---

## Verification (Phase 1 done = this passes)

**Automated (Pest/PHPUnit, `Process::fake()`):**
- POST a chat message → assert user message persisted, `RunPlannerJob` ran, expected `Task` rows exist (correct `repository_id`, `title`, `status=queued`, shared `batch_id`), and a `hermes` summary message exists.
- JSON-parse-failure fallback → exactly one fallback task.
- Security guard: Planner `DockerRunSpec` has `network=none` and `~/.claude` mount is `ro`.

**Manual (real container, dev mac):**
1. `php artisan migrate --seed`; build `hermes/base` + `hermes/planner`; ensure `~/.claude` authenticated.
2. Run `php artisan serve`, `npm run dev`, `php artisan queue:work --queue=default,tasks`.
3. In the chat UI send e.g. *"Add a healthcheck endpoint to the api repo and bump the README in the web repo."*
4. Confirm: planner container runs (`docker ps` / `task_logs`), JSON parsed, two `Task` rows mapped to the two repos, both rendered in the UI. Verify `Task::latest()->get()` in tinker.

**Definition of done:** app boots with React/Inertia chat; sending a message creates tasks via the (real or faked) Planner; tasks persist and render; `ProcessTaskJob` is inert behind `execute_tasks=false`; security tests pass.
