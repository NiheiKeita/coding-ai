<?php

namespace App\Http\Controllers;

use App\Enums\MessageRole;
use App\Http\Requests\SendMessageRequest;
use App\Jobs\RunPlannerJob;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    /**
     * チャット画面。会話一覧と、選択中の会話のメッセージ・タスクを返す。
     */
    public function index(?Conversation $conversation = null): Response
    {
        $conversation?->loadMissing([]);

        return Inertia::render('chat/index', [
            'conversations' => Conversation::query()
                ->latest('updated_at')
                ->get(['id', 'title', 'updated_at']),
            'conversation' => $conversation?->only(['id', 'title']),
            'messages' => $conversation
                ? $conversation->messages()->oldest()->get(['id', 'role', 'content', 'created_at'])
                : [],
            'tasks' => $conversation
                ? $conversation->tasks()
                    ->with('repository:id,name')
                    ->latest()
                    ->get(['id', 'repository_id', 'batch_id', 'title', 'status', 'pr_number', 'pr_url', 'created_at', 'completed_at'])
                : [],
        ]);
    }

    /**
     * 新しい会話を作成する。
     */
    public function store(): RedirectResponse
    {
        $conversation = Conversation::create();

        return redirect()->route('chat.show', $conversation);
    }

    /**
     * メッセージを送信し、判断役ジョブを投入する。
     */
    public function message(SendMessageRequest $request, Conversation $conversation): RedirectResponse
    {
        $content = $request->string('content')->toString();

        $conversation->messages()->create([
            'role' => MessageRole::User,
            'content' => $content,
        ]);

        // 最初のユーザーメッセージを会話タイトルにする
        if ($conversation->title === null) {
            $conversation->update(['title' => Str::limit($content, 50)]);
        } else {
            $conversation->touch();
        }

        RunPlannerJob::dispatch($conversation, $content);

        return redirect()->route('chat.show', $conversation);
    }
}
