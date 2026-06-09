<?php

namespace App\Jobs\Middleware;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * 同時に実行されるタスク数を config('hermes.max_concurrent_tasks') 以下に抑える。
 *
 * N 個のスロットロックのいずれかを取得できればジョブを実行し、
 * 取れなければジョブをキューに戻す（数秒後に再試行）。
 * cache ドライバの atomic lock を使うため、複数ワーカープロセスでも上限を守れる。
 */
class LimitTaskConcurrency
{
    public function handle(object $job, Closure $next): void
    {
        $limit = max(1, (int) config('hermes.max_concurrent_tasks', 2));

        for ($slot = 0; $slot < $limit; $slot++) {
            $lock = Cache::lock("hermes:task-slot:{$slot}", 3600);

            if ($lock->get()) {
                try {
                    $next($job);
                } finally {
                    $lock->release();
                }

                return;
            }
        }

        // 空きスロットが無い → 後で再試行（重複ディスパッチにならないよう release）
        $job->release(10);
    }
}
