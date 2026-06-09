<?php

namespace App\Services\Task;

use App\Models\Task;

/**
 * 実装役（claude）へ渡すプロンプトを組み立てる。
 * タスク固有の指示に、共通の実行ルールを付与する。
 */
class CoderPromptBuilder
{
    public function build(Task $task): string
    {
        $instructions = $task->prompt;

        return <<<PROMPT
        あなたはこのリポジトリ（カレントディレクトリ /work）でコード修正を行う実装者です。
        作業ブランチは作成済みです。現在のブランチ上で作業してください。

        # タスク
        {$instructions}

        # 実行ルール（厳守）
        1. 上記タスクに沿ってコードを修正する。
        2. リポジトリに AGENTS.md があれば読み、記載のテスト・lint コマンドを実行する。
           無ければ一般的な方法（composer test / npm test / npm run lint 等）で検証する。
        3. 変更を `git add` し、意味のあるメッセージで `git commit` する。
        4. PR のタイトルと本文を `/work/.hermes/pr.md` に書き出す（1行目=タイトル、空行、以降=本文）。
        5. **push はしない**（このコンテナに GitHub の権限はない）。
        PROMPT;
    }
}
