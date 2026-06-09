<?php

namespace App\Jobs;

use App\Enums\LogStream;
use App\Enums\MessageRole;
use App\Enums\TaskStatus;
use App\Jobs\Middleware\LimitTaskConcurrency;
use App\Models\Message;
use App\Models\Task;
use App\Services\Claude\ClaudeCredentials;
use App\Services\Docker\DockerRunner;
use App\Services\Docker\DockerRunSpec;
use App\Services\Git\ReferenceRepoManager;
use App\Services\GitHub\GitHubService;
use App\Services\Task\CoderPromptBuilder;
use App\Services\Task\ContainerSpecFactory;
use App\Services\Workspace\WorkspaceManager;
use App\Support\TaskStateMachine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * タスク実行パイプラインのオーケストレータ。
 *
 * 1. 参照リポジトリ同期 → ホストで clone --local + ブランチ作成
 * 2. 準備コンテナ（composer/npm install）
 * 3. 実装コンテナ（claude で修正・test/lint・commit・pr.md）
 * 4. Worker が新規 commit の実在を検証
 * 5. GitHub へ push → API で PR 作成（トークンあり & GitHub URL のときのみ）
 *
 * config('hermes.execute_tasks') が false の場合は何もしない。
 * 失敗時はエラーログをプロンプトに追記して最大 max_retries 回まで再投入する。
 */
class ProcessTaskJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // リトライは retry_count で手動制御する

    public function __construct(
        public readonly Task $task,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new LimitTaskConcurrency,
            // 同一リポジトリの参照/ブランチを同時に触らない
            (new WithoutOverlapping('hermes-repo:'.($this->task->repository_id ?? 'none')))
                ->releaseAfter(30)
                ->expireAfter(3600),
        ];
    }

    public function handle(
        ReferenceRepoManager $refManager,
        WorkspaceManager $workspace,
        ContainerSpecFactory $specFactory,
        CoderPromptBuilder $coderPrompt,
        DockerRunner $runner,
        ClaudeCredentials $credentials,
        GitHubService $github,
        TaskStateMachine $sm,
    ): void {
        if (! config('hermes.execute_tasks')) {
            $this->task->logs()->create([
                'stream' => LogStream::System,
                'content' => 'execute_tasks=false のため実行をスキップしました。',
            ]);

            return;
        }

        $sm->transition($this->task, TaskStatus::Running);
        $this->log(LogStream::System, '実行開始');

        try {
            if ($this->task->repository === null) {
                throw new RuntimeException('リポジトリが特定されていないため実行できません。');
            }

            // 1. 参照リポジトリ最新化（Worker・トークンあり）
            $reference = $refManager->sync($this->task->repository);

            // 2. ワークスペース作成 → ホストで clone --local + ブランチ作成（高速・ハードリンク）
            $work = $workspace->create($this->task);
            $branch = config('hermes.git.branch_prefix').$this->task->id;
            $workspace->cloneAndBranch($this->task, $reference, $branch);

            // 3. 準備コンテナで composer/npm install（トークンあり）
            $this->runContainer($runner, $specFactory->prepare($this->task, $work), '準備');

            $baseSha = $workspace->headSha($this->task);

            // 4. プロンプト + Claude 認証を .hermes へ配置
            $workspace->putHermesFile($this->task, 'prompt.txt', $coderPrompt->build($this->task));
            if (($creds = $credentials->resolve()) !== null) {
                $workspace->putHermesFile($this->task, '.credentials.json', $creds, 0600);
            }

            // 5. 実装コンテナ（claude で修正・test/lint・commit・pr.md）
            $this->runContainer($runner, $specFactory->coder($this->task, $work), '実装');

            // 6. 新規 commit の実在を検証
            $headSha = $workspace->headSha($this->task);
            if ($headSha === null) {
                throw new RuntimeException('git リポジトリの状態を取得できませんでした。');
            }
            if ($headSha === $baseSha) {
                throw new RuntimeException('新規 commit がありません（実装が完了していない可能性）。');
            }

            $this->log(LogStream::System, "commit 確認: {$headSha} / branch {$branch}");

            // 7. push + PR 作成（トークンあり & GitHub URL のときのみ）
            if ($github->supports($this->task->repository)) {
                [$prTitle, $prBody] = $this->parsePrMarkdown($workspace->readPrMarkdown($this->task));

                $this->log(LogStream::System, "git push: {$branch}");
                $github->push($this->task, $work, $branch);

                $pr = $github->createPullRequest(
                    $this->task->repository,
                    $prTitle ?? $this->task->title,
                    $prBody ?? '',
                    $branch,
                    $this->task->repository->default_branch,
                );

                $sm->transition($this->task, TaskStatus::Completed, [
                    'branch_name' => $branch,
                    'pr_number' => $pr['number'],
                    'pr_url' => $pr['url'],
                ]);
                $this->log(LogStream::System, "PR 作成: #{$pr['number']} {$pr['url']}");
                $this->hermesMessage("✅ PR を作成しました PR #{$pr['number']}\n{$pr['url']}");
            } else {
                // トークン未設定 / 非 GitHub: ローカル commit までで完了
                $sm->transition($this->task, TaskStatus::Completed, ['branch_name' => $branch]);
                $this->hermesMessage("✅ ローカルで修正・commit まで完了しました（branch: {$branch}）。GitHub トークン未設定のため push/PR はスキップしました。");
            }
        } catch (Throwable $e) {
            $this->handleFailure($sm, $e);
        }
    }

    /**
     * コンテナを実行し、出力を task_logs にストリーミング保存する。失敗時は例外。
     */
    private function runContainer(DockerRunner $runner, DockerRunSpec $spec, string $label): void
    {
        $this->log(LogStream::System, "{$label}コンテナ開始: {$spec->name}");
        $this->task->update(['container_id' => $spec->name]);

        try {
            $result = $runner->runStreaming($spec, function (string $type, string $chunk) {
                $this->log($type === 'out' ? LogStream::Stdout : LogStream::Stderr, $chunk);
            });
        } catch (ProcessTimedOutException $e) {
            // タイムアウト: コンテナを強制停止してから失敗扱い（→リトライ）
            $runner->kill($spec->name);
            throw new RuntimeException("{$label}コンテナがタイムアウトしました ({$spec->timeout}秒)");
        }

        if ($result->failed()) {
            throw new RuntimeException("{$label}コンテナが失敗しました (exit {$result->exitCode})");
        }
    }

    /**
     * pr.md を「1行目=タイトル / 空行 / 以降=本文」として分解する。
     *
     * @return array{0: ?string, 1: ?string} [title, body]
     */
    private function parsePrMarkdown(?string $markdown): array
    {
        if ($markdown === null || trim($markdown) === '') {
            return [null, null];
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($markdown));
        $title = ltrim(array_shift($lines), "# \t");
        $body = ltrim(implode("\n", $lines));

        return [$title !== '' ? $title : null, $body !== '' ? $body : null];
    }

    /**
     * 失敗時: 上限まではエラーログをプロンプトに追記して再投入、超えたら FAILED。
     */
    private function handleFailure(TaskStateMachine $sm, Throwable $e): void
    {
        $this->log(LogStream::System, 'エラー: '.$e->getMessage());
        $maxRetries = (int) config('hermes.max_retries', 2);

        if ($this->task->retry_count < $maxRetries) {
            $recentErrors = $this->task->logs()
                ->where('stream', LogStream::Stderr)
                ->latest()->take(20)->pluck('content')
                ->reverse()->implode('');

            $augmentedPrompt = $this->task->prompt
                ."\n\n# 前回失敗時のログ（参考に修正してください）\n"
                .Str::limit($recentErrors, 2000)
                ."\n失敗理由: ".$e->getMessage();

            $sm->transition($this->task, TaskStatus::Queued, [
                'retry_count' => $this->task->retry_count + 1,
                'prompt' => $augmentedPrompt,
            ]);

            $this->log(LogStream::System, "リトライします ({$this->task->retry_count}/{$maxRetries})");
            self::dispatch($this->task);

            return;
        }

        $sm->transition($this->task, TaskStatus::Failed, [
            'error_message' => Str::limit($e->getMessage(), 1000),
        ]);
        $this->hermesMessage('❌ 作業に失敗しました: '.Str::limit($e->getMessage(), 300));
    }

    private function log(LogStream $stream, string $content): void
    {
        $this->task->logs()->create(['stream' => $stream, 'content' => $content]);
    }

    private function hermesMessage(string $content): void
    {
        Message::create([
            'conversation_id' => $this->task->conversation_id,
            'role' => MessageRole::Hermes,
            'content' => $content,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        // ハードクラッシュ（OOM 等）時の保険
        if (! $this->task->status->isTerminal()) {
            $this->task->update([
                'status' => TaskStatus::Failed,
                'error_message' => Str::limit($exception?->getMessage() ?? 'unknown error', 1000),
                'completed_at' => now(),
            ]);
        }
    }
}
