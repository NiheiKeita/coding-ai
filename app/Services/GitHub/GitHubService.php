<?php

namespace App\Services\GitHub;

use App\Models\Repository;
use App\Models\Task;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * GitHub と通信する操作（push / PR 作成）を担う。Worker（トークンあり）側でのみ実行。
 *
 * AI コンテナには一切渡さない。トークンが未設定、または git_url が GitHub でない場合は
 * supports() が false を返し、呼び出し側はローカル commit までで完了する。
 */
class GitHubService
{
    public function __construct(
        private readonly ?string $token,
        private readonly string $apiBase = 'https://api.github.com',
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->token);
    }

    /**
     * このリポジトリで push / PR 作成が可能か（トークンあり & GitHub URL）。
     */
    public function supports(Repository $repository): bool
    {
        return $this->isConfigured() && $this->parseRepo($repository->git_url) !== null;
    }

    /**
     * 作業ブランチを GitHub のリモートへ push する。
     */
    public function push(Task $task, string $workPath, string $branch): void
    {
        $url = $this->authenticatedUrl($task->repository->git_url);

        $result = Process::timeout(300)->run([
            'git', '-C', $workPath, '-c', 'safe.directory='.$workPath,
            'push', $url, "{$branch}:{$branch}",
        ]);

        if ($result->failed()) {
            throw new RuntimeException('git push に失敗: '.trim($result->errorOutput() ?: $result->output()));
        }
    }

    /**
     * PR を作成し、{number, url} を返す。
     *
     * @return array{number: int, url: string}
     */
    public function createPullRequest(Repository $repository, string $title, string $body, string $head, string $base): array
    {
        $parsed = $this->parseRepo($repository->git_url);
        if ($parsed === null) {
            throw new RuntimeException("GitHub リポジトリを特定できません: {$repository->git_url}");
        }

        $response = Http::withToken($this->token)
            ->acceptJson()
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->post("{$this->apiBase}/repos/{$parsed['owner']}/{$parsed['repo']}/pulls", [
                'title' => $title,
                'head' => $head,
                'base' => $base,
                'body' => $body,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('PR 作成に失敗 (HTTP '.$response->status().'): '.$response->body());
        }

        return [
            'number' => (int) $response->json('number'),
            'url' => (string) $response->json('html_url'),
        ];
    }

    /**
     * git_url から owner/repo を取り出す。
     *
     * 対応: git@github.com:owner/repo(.git) / https://github.com/owner/repo(.git)
     *
     * @return array{owner: string, repo: string}|null
     */
    public function parseRepo(string $gitUrl): ?array
    {
        if (preg_match('#github\.com[:/]([^/]+)/([^/]+?)(?:\.git)?/?$#', $gitUrl, $m) === 1) {
            return ['owner' => $m[1], 'repo' => $m[2]];
        }

        return null;
    }

    /**
     * push 用にトークンを埋め込んだ https URL を返す。
     */
    private function authenticatedUrl(string $gitUrl): string
    {
        $parsed = $this->parseRepo($gitUrl);
        if ($parsed === null) {
            throw new RuntimeException("GitHub リポジトリを特定できません: {$gitUrl}");
        }

        return "https://x-access-token:{$this->token}@github.com/{$parsed['owner']}/{$parsed['repo']}.git";
    }
}
