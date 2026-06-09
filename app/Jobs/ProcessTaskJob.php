<?php

namespace App\Jobs;

use App\Enums\LogStream;
use App\Models\Task;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * タスク実行パイプライン（準備→実装→commit検証→push→PR）のオーケストレータ。
 *
 * Phase 1 では config('hermes.execute_tasks') = false のため何もしない。
 * Phase 2 以降で本体を実装する。
 */
class ProcessTaskJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly Task $task,
    ) {}

    public function handle(): void
    {
        if (! config('hermes.execute_tasks')) {
            $this->task->logs()->create([
                'stream' => LogStream::System,
                'content' => 'execute_tasks=false のため実行をスキップしました（Phase 1）。',
            ]);

            return;
        }

        // Phase 2: 準備コンテナ → 実装コンテナ → commit 検証
        // Phase 3: Worker による push → GitHub API で PR 作成
    }
}
