<?php

namespace App\Services\Planner;

use App\Models\Conversation;
use App\Models\Repository;
use Illuminate\Support\Collection;

/**
 * 判断役（Planner）へ渡すプロンプト文字列を組み立てる。
 */
class PlannerPromptBuilder
{
    public function __construct(
        private readonly int $historyLimit = 10,
    ) {}

    /**
     * @param  Collection<int, Repository>  $repositories
     */
    public function build(Conversation $conversation, string $request, Collection $repositories): string
    {
        $repoList = $repositories
            ->map(fn (Repository $repo) => sprintf(
                "- %s (default branch: %s)\n    %s",
                $repo->name,
                $repo->default_branch,
                $repo->description ?? '(説明なし)'
            ))
            ->implode("\n");

        $history = $conversation->messages()
            ->latest()
            ->take($this->historyLimit)
            ->get()
            ->reverse()
            ->map(fn ($message) => "[{$message->role->value}] {$message->content}")
            ->implode("\n");

        return <<<PROMPT
        あなたは開発依頼をタスクに分解する「判断役」です。
        ユーザーの依頼を、リポジトリごとに独立したタスクへ分解してください。

        # 利用可能なリポジトリ
        {$repoList}

        # 直近の会話履歴
        {$history}

        # 今回の依頼
        {$request}

        # 出力フォーマット（厳守）
        - JSON 配列のみを出力すること。前後に説明文・コードフェンス・余計な文字を一切付けないこと。
        - 各要素は次の形:
          {"repository": "<上記リストにある正確なリポジトリ名>", "title": "<短いタスク名>", "prompt": "<実装役（コーディングAI）への詳細な指示>"}
        - 1つの依頼に複数リポジトリが関わる場合は、リポジトリごとに要素を分けること。
        - リポジトリ間の依存解決はしない（各タスクは独立・並列に扱う）。

        # 出力例
        [{"repository":"app-server","title":"型修正","prompt":"Swagger 定義に合わせて..."}]
        PROMPT;
    }
}
