<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Jobs\ProcessTaskJob;
use App\Models\Conversation;
use App\Models\Repository;
use App\Models\Task;
use App\Services\Task\CoderPromptBuilder;
use App\Services\Task\ContainerSpecFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProcessTaskTest extends TestCase
{
    use RefreshDatabase;

    private function makeTask(array $attributes = []): Task
    {
        $repository = Repository::create([
            'name' => 'app-server',
            'git_url' => 'git@github.com:example/app-server.git',
            'default_branch' => 'main',
            'description' => 'API',
        ]);
        $conversation = Conversation::create();

        return $conversation->tasks()->create(array_merge([
            'repository_id' => $repository->id,
            'batch_id' => 'batch-1',
            'title' => 'テスト',
            'status' => TaskStatus::Queued,
            'prompt' => 'README を更新して',
        ], $attributes));
    }

    public function test_coder_spec_carries_no_tokens(): void
    {
        Config::set('hermes.tokens.github', 'ghp_secret');
        Config::set('hermes.tokens.composer_auth', '{"x":"y"}');
        Config::set('hermes.tokens.npm_token', 'npm_secret');

        $spec = app(ContainerSpecFactory::class)->coder($this->makeTask(), '/work');

        // GitHub/composer/npm トークンが env に一切含まれない
        $this->assertArrayNotHasKey('GITHUB_TOKEN', $spec->env);
        $this->assertArrayNotHasKey('COMPOSER_AUTH', $spec->env);
        $this->assertArrayNotHasKey('NPM_TOKEN', $spec->env);
        $this->assertStringNotContainsString('ghp_secret', implode(' ', $spec->toArguments()));

        // マウントは /work のみ（書き込み可）
        $this->assertCount(1, $spec->mounts);
        $this->assertSame('/work', $spec->mounts[0]->container);
        $this->assertFalse($spec->mounts[0]->readOnly);
    }

    public function test_prepare_spec_carries_tokens_for_install(): void
    {
        Config::set('hermes.tokens.github', 'ghp_secret');

        $spec = app(ContainerSpecFactory::class)->prepare($this->makeTask(), '/work');

        // install のためトークンは準備コンテナにのみ渡す
        $this->assertSame('ghp_secret', $spec->env['GITHUB_TOKEN']);

        // clone/branch はホスト側で済むため /work のみ rw マウント
        $this->assertCount(1, $spec->mounts);
        $work = collect($spec->mounts)->firstWhere('container', '/work');
        $this->assertNotNull($work);
        $this->assertFalse($work->readOnly);
    }

    public function test_coder_prompt_includes_task_and_forbids_push(): void
    {
        $prompt = app(CoderPromptBuilder::class)->build($this->makeTask(['prompt' => 'XYZ を直して']));

        $this->assertStringContainsString('XYZ を直して', $prompt);
        $this->assertStringContainsString('push はしない', $prompt);
        $this->assertStringContainsString('/work/.hermes/pr.md', $prompt);
    }

    public function test_skips_when_execute_tasks_disabled(): void
    {
        Config::set('hermes.execute_tasks', false);
        $task = $this->makeTask();

        app()->call([new ProcessTaskJob($task), 'handle']);

        $task->refresh();
        $this->assertSame(TaskStatus::Queued, $task->status); // 状態は変わらない
        $this->assertStringContainsString('スキップ', $task->logs()->first()->content);
    }

    public function test_container_failure_triggers_retry(): void
    {
        Config::set('hermes.execute_tasks', true);
        Config::set('hermes.max_retries', 2);
        Queue::fake(); // 再投入を実行せず検証する

        // git(参照同期) は成功、docker(コンテナ) は失敗させる
        Process::fake([
            'docker*' => Process::result(output: '', errorOutput: 'boom', exitCode: 1),
            '*' => Process::result(output: 'ok'),
        ]);

        $task = $this->makeTask();
        app()->call([new ProcessTaskJob($task), 'handle']);

        $task->refresh();
        $this->assertSame(TaskStatus::Queued, $task->status); // リトライのため再 QUEUED
        $this->assertSame(1, $task->retry_count);
        $this->assertStringContainsString('前回失敗時のログ', $task->prompt);
        Queue::assertPushed(ProcessTaskJob::class);
    }

    public function test_marks_failed_after_retry_limit(): void
    {
        Config::set('hermes.execute_tasks', true);
        Config::set('hermes.max_retries', 2);
        Queue::fake();

        Process::fake([
            'docker*' => Process::result(output: '', errorOutput: 'boom', exitCode: 1),
            '*' => Process::result(output: 'ok'),
        ]);

        // すでに上限まで来ているタスク
        $task = $this->makeTask(['retry_count' => 2]);
        app()->call([new ProcessTaskJob($task), 'handle']);

        $task->refresh();
        $this->assertSame(TaskStatus::Failed, $task->status);
        $this->assertNotNull($task->error_message);
        Queue::assertNotPushed(ProcessTaskJob::class); // もう再投入しない
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $task->conversation_id,
            'role' => 'hermes',
        ]);
    }
}
