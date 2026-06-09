<?php

namespace App\Services\Planner;

use App\Enums\MessageRole;
use App\Enums\TaskStatus;
use App\Jobs\ProcessTaskJob;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Repository;
use App\Models\Task;
use App\Services\Claude\ClaudeCredentials;
use App\Services\Docker\DockerRunner;
use App\Services\Docker\DockerRunSpec;
use App\Services\Docker\Mount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * 判断役コンテナを起動して依頼をタスクへ分解し、Task 行を生成する。
 */
class PlannerService
{
    public function __construct(
        private readonly DockerRunner $runner,
        private readonly PlannerPromptBuilder $promptBuilder,
        private readonly ClaudeCredentials $credentials,
    ) {}

    /**
     * 依頼を分解して Task 行を生成し、結果を hermes メッセージとして残す。
     *
     * @return Collection<int, Task>
     */
    public function plan(Conversation $conversation, string $request): Collection
    {
        $repositories = Repository::all();
        $batchId = (string) Str::uuid();

        $prompt = $this->promptBuilder->build($conversation, $request, $repositories);

        $inputDir = storage_path('app/planner/'.$batchId);
        File::ensureDirectoryExists($inputDir);
        File::put($inputDir.'/prompt.txt', $prompt);

        // Claude サブスク認証をプラットフォーム差を吸収して input ディレクトリへ配置する。
        // entrypoint がコンテナ内 $HOME/.claude へ展開する。
        $creds = $this->credentials->resolve();
        if ($creds !== null) {
            File::put($inputDir.'/.credentials.json', $creds);
            chmod($inputDir.'/.credentials.json', 0600);
        }

        try {
            $spec = $this->buildSpec("hermes-planner-{$batchId}", $inputDir);
            $result = $this->runner->runSync($spec);

            $planned = $result->successful()
                ? $this->parseResponse($result->stdout)
                : null;
        } finally {
            File::deleteDirectory($inputDir);
        }

        $tasks = ($planned === null || $planned->isEmpty())
            ? $this->fallback($conversation, $request, $batchId, $repositories)
            : $this->persist($conversation, $batchId, $planned, $repositories);

        // 生成した各タスクを実行パイプラインへ投入する
        // （execute_tasks=false の場合 ProcessTaskJob 側でスキップされる）
        $tasks->each(fn (Task $task) => ProcessTaskJob::dispatch($task));

        return $tasks;
    }

    /**
     * 判断役コンテナの実行仕様を組み立てる。
     *
     * セキュリティ不変条件: GitHub/composer/npm トークンを env に渡さない。
     * 入力（プロンプト + Claude 認証）は /input へ :ro マウントのみ。
     * 判断役は claude が Anthropic API に通信するためネットワークは必要（トークンを渡さないことが肝）。
     */
    public function buildSpec(string $name, string $hostInputDir): DockerRunSpec
    {
        $docker = config('hermes.docker');

        return new DockerRunSpec(
            image: config('hermes.images.planner'),
            name: $name,
            mounts: [
                new Mount($hostInputDir, '/input', readOnly: true),
            ],
            network: $docker['ai_network'],
            env: [],
            command: [],
            memory: $docker['memory'],
            cpus: $docker['cpus'],
            timeout: $docker['planner_timeout'],
        );
    }

    /**
     * 判断役の stdout を防御的にパースして PlannedTask 配列を得る。失敗時は null。
     *
     * @return Collection<int, PlannedTask>|null
     */
    public function parseResponse(string $stdout): ?Collection
    {
        $json = $this->extractJsonArray(trim($stdout));

        if ($json === null) {
            return null;
        }

        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            return null;
        }

        $tasks = collect($decoded)
            ->filter(fn ($element) => is_array($element)
                && filled($element['repository'] ?? null)
                && filled($element['title'] ?? null)
                && filled($element['prompt'] ?? null))
            ->map(fn (array $element) => new PlannedTask(
                repository: (string) $element['repository'],
                title: (string) $element['title'],
                prompt: (string) $element['prompt'],
            ))
            ->values();

        return $tasks->isEmpty() ? null : $tasks;
    }

    /**
     * 文字列から最初の JSON 配列部分を取り出す。
     */
    private function extractJsonArray(string $text): ?string
    {
        if (str_starts_with($text, '[')) {
            return $text;
        }

        // コードフェンスや前後の説明文を含む場合に最初の [...] を抽出
        if (preg_match('/\[.*\]/s', $text, $matches) === 1) {
            return $matches[0];
        }

        return null;
    }

    /**
     * パース済みタスクを Task 行として永続化し、hermes メッセージを残す。
     *
     * @param  Collection<int, PlannedTask>  $planned
     * @param  Collection<int, Repository>  $repositories
     * @return Collection<int, Task>
     */
    private function persist(
        Conversation $conversation,
        string $batchId,
        Collection $planned,
        Collection $repositories,
    ): Collection {
        $byName = $repositories->keyBy(fn (Repository $repo) => Str::lower($repo->name));

        $tasks = $planned->map(function (PlannedTask $plannedTask) use ($conversation, $batchId, $byName) {
            $repository = $byName->get(Str::lower($plannedTask->repository));

            return $conversation->tasks()->create([
                'repository_id' => $repository?->id,
                'batch_id' => $batchId,
                'title' => $plannedTask->title,
                'status' => TaskStatus::Queued,
                'prompt' => $plannedTask->prompt,
            ]);
        });

        $this->summaryMessage($conversation, $tasks);

        return $tasks;
    }

    /**
     * 分解失敗時のフォールバック: 依頼を丸ごと1タスクにする。
     *
     * @param  Collection<int, Repository>  $repositories
     * @return Collection<int, Task>
     */
    private function fallback(
        Conversation $conversation,
        string $request,
        string $batchId,
        Collection $repositories,
    ): Collection {
        $defaultName = config('hermes.default_repository');
        $repository = $defaultName
            ? $repositories->first(fn (Repository $repo) => Str::lower($repo->name) === Str::lower($defaultName))
            : null;

        $task = $conversation->tasks()->create([
            'repository_id' => $repository?->id,
            'batch_id' => $batchId,
            'title' => Str::limit($request, 60),
            'status' => TaskStatus::Queued,
            'prompt' => $request,
        ]);

        $tasks = collect([$task]);
        $this->summaryMessage($conversation, $tasks, fallback: true);

        return $tasks;
    }

    /**
     * 分解結果のサマリを hermes メッセージとして残す。
     *
     * @param  Collection<int, Task>  $tasks
     */
    private function summaryMessage(Conversation $conversation, Collection $tasks, bool $fallback = false): void
    {
        $lines = $tasks->map(function (Task $task) {
            $repo = $task->repository?->name ?? '(リポジトリ未特定)';

            return "- [{$repo}] {$task->title}";
        })->implode("\n");

        $header = $fallback
            ? '依頼を分解できなかったため、丸ごと1タスクとして登録しました。'
            : "依頼を {$tasks->count()} 件のタスクに分解しました。";

        Message::create([
            'conversation_id' => $conversation->id,
            'role' => MessageRole::Hermes,
            'content' => "{$header}\n\n{$lines}",
        ]);
    }
}
