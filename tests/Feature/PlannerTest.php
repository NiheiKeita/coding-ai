<?php

namespace Tests\Feature;

use App\Enums\MessageRole;
use App\Enums\TaskStatus;
use App\Models\Conversation;
use App\Models\Repository;
use App\Models\User;
use App\Services\Planner\PlannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class PlannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Repository::create([
            'name' => 'app-server',
            'git_url' => 'git@github.com:example/app-server.git',
            'default_branch' => 'main',
            'description' => 'バックエンドAPI',
        ]);
        Repository::create([
            'name' => 'frontend',
            'git_url' => 'git@github.com:example/frontend.git',
            'default_branch' => 'main',
            'description' => 'フロントエンド',
        ]);
    }

    public function test_message_is_decomposed_into_tasks(): void
    {
        $json = json_encode([
            ['repository' => 'app-server', 'title' => '型修正', 'prompt' => 'Swaggerに合わせて型を直す'],
            ['repository' => 'frontend', 'title' => '型修正', 'prompt' => 'API型に合わせる'],
        ]);
        Process::fake(['*' => Process::result(output: $json)]);

        $conversation = Conversation::create();

        $this->actingAs(User::factory()->create())
            ->post("/chat/{$conversation->id}/messages", [
                'content' => 'app-server と frontend の型を直して',
            ])
            ->assertRedirect("/chat/{$conversation->id}");

        // ユーザーメッセージが保存されている
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => MessageRole::User->value,
            'content' => 'app-server と frontend の型を直して',
        ]);

        // 2タスクが生成され、リポジトリが正しくマッピングされている
        $tasks = $conversation->tasks()->with('repository')->get();
        $this->assertCount(2, $tasks);
        $this->assertEqualsCanonicalizing(
            ['app-server', 'frontend'],
            $tasks->map(fn ($t) => $t->repository->name)->all()
        );
        $this->assertTrue($tasks->every(fn ($t) => $t->status === TaskStatus::Queued));

        // 同一 batch_id で束ねられている
        $this->assertCount(1, $tasks->pluck('batch_id')->unique());

        // hermes のサマリメッセージが残っている
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => MessageRole::Hermes->value,
        ]);
    }

    public function test_parse_failure_falls_back_to_single_task(): void
    {
        Process::fake(['*' => Process::result(output: 'これはJSONではない返答です')]);

        $conversation = Conversation::create();

        $this->actingAs(User::factory()->create())
            ->post("/chat/{$conversation->id}/messages", [
                'content' => '何かよくわからない依頼',
            ]);

        $tasks = $conversation->tasks()->get();
        $this->assertCount(1, $tasks);
        $this->assertSame('何かよくわからない依頼', $tasks->first()->prompt);
        $this->assertSame(TaskStatus::Queued, $tasks->first()->status);
    }

    public function test_planner_spec_enforces_security_invariants(): void
    {
        $spec = app(PlannerService::class)->buildSpec('hermes-planner-test', '/tmp/input');

        // セキュリティの肝: AI コンテナに GitHub/composer/npm トークンを一切渡さない
        $this->assertEmpty($spec->env);

        // 入力（プロンプト + Claude 認証）は /input へ読み取り専用でマウントされる
        $inputMount = collect($spec->mounts)
            ->first(fn ($m) => $m->container === '/input');
        $this->assertNotNull($inputMount);
        $this->assertTrue($inputMount->readOnly);

        // 余計な書き込み可能マウントや host トークンのマウントが無い
        $this->assertCount(1, $spec->mounts);
    }

    public function test_planner_can_reach_network_for_anthropic_api(): void
    {
        // 判断役は claude が Anthropic API に通信するため、ネットワークを遮断しない。
        // 既定では --network を付けず default bridge を使う。
        $spec = app(PlannerService::class)->buildSpec('hermes-planner-test', '/tmp/input');

        $this->assertNotSame('none', $spec->network);
        $this->assertNotContains('none', $spec->toArguments());
    }
}
