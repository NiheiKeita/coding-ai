<?php

namespace App\Support;

use App\Enums\TaskStatus;
use App\Models\Task;
use InvalidArgumentException;

/**
 * タスクの状態遷移を一元管理する。
 * Job / Controller はすべてここを経由して状態を変える。
 */
class TaskStateMachine
{
    /**
     * 許可される遷移。
     *
     * @var array<string, list<TaskStatus>>
     */
    private const TRANSITIONS = [
        'queued' => [TaskStatus::Running, TaskStatus::Failed],
        'running' => [TaskStatus::Completed, TaskStatus::Failed, TaskStatus::Queued],
        'completed' => [],
        'failed' => [TaskStatus::Queued], // リトライで再投入
    ];

    public function canTransition(TaskStatus $from, TaskStatus $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from->value] ?? [], true);
    }

    /**
     * タスクを指定状態へ遷移させ、関連フィールドを更新して保存する。
     *
     * @param  array<string, mixed>  $attributes  併せて更新する属性
     */
    public function transition(Task $task, TaskStatus $to, array $attributes = []): Task
    {
        $from = $task->status;

        if (! $this->canTransition($from, $to)) {
            throw new InvalidArgumentException(
                "Invalid task transition: {$from->value} -> {$to->value}"
            );
        }

        $task->status = $to;

        if ($to === TaskStatus::Running && $task->started_at === null) {
            $task->started_at = now();
        }

        if ($to->isTerminal()) {
            $task->completed_at = now();
        }

        $task->fill($attributes);
        $task->save();

        return $task;
    }
}
