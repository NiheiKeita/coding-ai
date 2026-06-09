<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Jobs\ProcessTaskJob;
use App\Models\Conversation;
use App\Models\Repository;
use App\Models\Task;
use App\Models\User;
use App\Services\Claude\ClaudeCredentials;
use App\Services\Docker\ContainerResult;
use App\Services\Docker\DockerRunner;
use App\Services\Git\ReferenceRepoManager;
use App\Services\GitHub\GitHubService;
use App\Services\Workspace\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class PrFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeTask(): Task
    {
        $repository = Repository::create([
            'name' => 'app-server',
            'git_url' => 'git@github.com:acme/app-server.git',
            'default_branch' => 'main',
            'description' => 'API',
        ]);

        return Conversation::create()->tasks()->create([
            'repository_id' => $repository->id,
            'batch_id' => 'b1',
            'title' => 'タスク',
            'status' => TaskStatus::Queued,
            'prompt' => 'なにか直して',
        ]);
    }

    private function fakeCollaborators(bool $supportsGitHub, ?array $pr = null): void
    {
        Config::set('hermes.execute_tasks', true);

        $this->mock(ReferenceRepoManager::class, fn ($m) => $m->shouldReceive('sync')->andReturn('/ref'));

        $this->mock(WorkspaceManager::class, function ($m) {
            $m->shouldReceive('create')->andReturn('/work');
            $m->shouldReceive('cloneAndBranch')->andReturnNull();
            $m->shouldReceive('putHermesFile')->andReturn('/work/.hermes/x');
            $m->shouldReceive('headSha')->andReturn('AAA', 'BBB'); // base != head → commit あり
            $m->shouldReceive('readPrMarkdown')->andReturn("PR タイトル\n\nPR 本文です");
        });

        $this->mock(DockerRunner::class, fn ($m) => $m->shouldReceive('runStreaming')
            ->andReturn(new ContainerResult(0, '', '')));

        $this->mock(ClaudeCredentials::class, fn ($m) => $m->shouldReceive('resolve')->andReturnNull());

        $this->mock(GitHubService::class, function ($m) use ($supportsGitHub, $pr) {
            $m->shouldReceive('supports')->andReturn($supportsGitHub);
            $m->shouldReceive('push')->andReturnNull();
            if ($pr !== null) {
                $m->shouldReceive('createPullRequest')->andReturn($pr);
            }
        });
    }

    public function test_pushes_and_creates_pr_when_configured(): void
    {
        $this->fakeCollaborators(true, ['number' => 7, 'url' => 'https://github.com/acme/app-server/pull/7']);
        $task = $this->makeTask();

        app()->call([new ProcessTaskJob($task), 'handle']);

        $task->refresh();
        $this->assertSame(TaskStatus::Completed, $task->status);
        $this->assertSame(7, $task->pr_number);
        $this->assertSame('https://github.com/acme/app-server/pull/7', $task->pr_url);
        $this->assertSame('feature/hermes-'.$task->id, $task->branch_name);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $task->conversation_id,
            'role' => 'hermes',
        ]);
        $this->assertStringContainsString('PR #7', $task->conversation->messages()->where('role', 'hermes')->latest()->value('content'));
    }

    public function test_completes_locally_when_github_not_configured(): void
    {
        $this->fakeCollaborators(false);
        $task = $this->makeTask();

        app()->call([new ProcessTaskJob($task), 'handle']);

        $task->refresh();
        $this->assertSame(TaskStatus::Completed, $task->status);
        $this->assertNull($task->pr_number);
        $this->assertSame('feature/hermes-'.$task->id, $task->branch_name);
    }

    public function test_watch_page_renders(): void
    {
        $task = $this->makeTask();
        $task->logs()->create(['stream' => 'system', 'content' => 'テストログ']);

        $this->actingAs(User::factory()->create())
            ->get('/watch')
            ->assertOk();
    }
}
