<?php

namespace App\Jobs;

use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Planner\PlannerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * 判断役コンテナを起動して依頼をタスクに分解する。
 * チャット POST を素早く返すため非同期実行する。
 */
class RunPlannerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly string $request,
    ) {}

    public function handle(PlannerService $planner): void
    {
        $planner->plan($this->conversation, $this->request);
    }

    public function failed(?Throwable $exception): void
    {
        Message::create([
            'conversation_id' => $this->conversation->id,
            'role' => MessageRole::System,
            'content' => '依頼の分解中にエラーが発生しました: '.($exception?->getMessage() ?? 'unknown error'),
        ]);
    }
}
