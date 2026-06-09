<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Models\Task;
use Inertia\Inertia;
use Inertia\Response;

class WatchController extends Controller
{
    /**
     * 稼働状況のライブ表示。直近タスクの状態 + ログ末尾を返す（5秒ポーリング）。
     */
    public function index(): Response
    {
        $tasks = Task::query()
            ->with('repository:id,name')
            ->latest('updated_at')
            ->take(30)
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'repository' => $task->repository?->name,
                'status' => $task->status->value,
                'retry_count' => $task->retry_count,
                'branch_name' => $task->branch_name,
                'pr_number' => $task->pr_number,
                'pr_url' => $task->pr_url,
                'error_message' => $task->error_message,
                'started_at' => $task->started_at?->toDateTimeString(),
                'completed_at' => $task->completed_at?->toDateTimeString(),
                // 実行中タスクはログ末尾を多めに、それ以外は控えめに
                'logs' => $task->logs()
                    ->latest('id')
                    ->take($task->status === TaskStatus::Running ? 40 : 10)
                    ->get(['stream', 'content', 'created_at'])
                    ->reverse()
                    ->values()
                    ->map(fn ($log) => [
                        'stream' => $log->stream->value,
                        'content' => $log->content,
                        'created_at' => $log->created_at?->toDateTimeString(),
                    ]),
            ]);

        return Inertia::render('watch/index', [
            'tasks' => $tasks,
        ]);
    }
}
