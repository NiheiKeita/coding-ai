import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, Send } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type TaskStatus = 'queued' | 'running' | 'completed' | 'failed';
type MessageRole = 'user' | 'hermes' | 'system';

interface ConversationSummary {
    id: number;
    title: string | null;
    updated_at: string;
}

interface ChatMessage {
    id: number;
    role: MessageRole;
    content: string;
    created_at: string;
}

interface Task {
    id: number;
    repository_id: number | null;
    batch_id: string;
    title: string;
    status: TaskStatus;
    pr_number: number | null;
    pr_url: string | null;
    repository: { id: number; name: string } | null;
}

interface Props {
    conversations: ConversationSummary[];
    conversation: { id: number; title: string | null } | null;
    messages: ChatMessage[];
    tasks: Task[];
}

const statusStyles: Record<TaskStatus, string> = {
    queued: 'bg-neutral-200 text-neutral-700 dark:bg-neutral-700 dark:text-neutral-200',
    running: 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-200',
    completed: 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-200',
    failed: 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-200',
};

const statusLabels: Record<TaskStatus, string> = {
    queued: '待機中',
    running: '実行中',
    completed: '完了',
    failed: '失敗',
};

const roleLabels: Record<MessageRole, string> = {
    user: 'あなた',
    hermes: 'Hermes',
    system: 'System',
};

export default function ChatIndex({ conversations, conversation, messages, tasks }: Props) {
    const { data, setData, post, processing, reset } = useForm({ content: '' });
    const threadRef = useRef<HTMLDivElement>(null);

    // 5秒ポーリングで messages / tasks を最新化
    useEffect(() => {
        if (!conversation) {
            return;
        }

        const timer = setInterval(() => {
            router.reload({ only: ['messages', 'tasks'] });
        }, 5000);

        return () => clearInterval(timer);
    }, [conversation]);

    useEffect(() => {
        threadRef.current?.scrollTo({ top: threadRef.current.scrollHeight });
    }, [messages]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!conversation || !data.content.trim()) {
            return;
        }

        post(`/chat/${conversation.id}/messages`, {
            preserveScroll: true,
            onSuccess: () => reset('content'),
        });
    };

    return (
        <>
            <Head title="Chat" />
            <div className="flex h-full flex-1 gap-4 overflow-hidden p-4">
                {/* 会話一覧 */}
                <Card className="flex w-64 shrink-0 flex-col gap-2 p-3">
                    <Button
                        onClick={() => router.post('/chat')}
                        className="w-full justify-start gap-2"
                        variant="secondary"
                    >
                        <Plus className="size-4" /> 新しいチャット
                    </Button>
                    <div className="flex flex-col gap-1 overflow-y-auto">
                        {conversations.map((c) => (
                            <Link
                                key={c.id}
                                href={`/chat/${c.id}`}
                                className={cn(
                                    'truncate rounded-md px-3 py-2 text-sm hover:bg-accent',
                                    conversation?.id === c.id && 'bg-accent font-medium',
                                )}
                            >
                                {c.title ?? '無題のチャット'}
                            </Link>
                        ))}
                        {conversations.length === 0 && (
                            <p className="px-3 py-2 text-sm text-muted-foreground">まだチャットがありません</p>
                        )}
                    </div>
                </Card>

                {/* メイン */}
                <div className="flex flex-1 flex-col gap-4 overflow-hidden">
                    {!conversation ? (
                        <Card className="flex flex-1 items-center justify-center text-muted-foreground">
                            「新しいチャット」から依頼を送ってください
                        </Card>
                    ) : (
                        <>
                            {/* タスク一覧 */}
                            {tasks.length > 0 && (
                                <Card className="flex flex-col gap-2 p-4">
                                    <h2 className="text-sm font-semibold text-muted-foreground">タスク</h2>
                                    <div className="flex flex-col gap-2">
                                        {tasks.map((task) => (
                                            <div
                                                key={task.id}
                                                className="flex items-center justify-between gap-2 rounded-md border p-2 text-sm"
                                            >
                                                <div className="flex min-w-0 items-center gap-2">
                                                    <Badge variant="outline">
                                                        {task.repository?.name ?? '未特定'}
                                                    </Badge>
                                                    <span className="truncate">{task.title}</span>
                                                </div>
                                                <div className="flex shrink-0 items-center gap-2">
                                                    {task.pr_url && (
                                                        <a
                                                            href={task.pr_url}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="text-blue-600 hover:underline"
                                                        >
                                                            PR #{task.pr_number}
                                                        </a>
                                                    )}
                                                    <span
                                                        className={cn(
                                                            'rounded-full px-2 py-0.5 text-xs font-medium',
                                                            statusStyles[task.status],
                                                        )}
                                                    >
                                                        {statusLabels[task.status]}
                                                    </span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </Card>
                            )}

                            {/* メッセージスレッド */}
                            <Card ref={threadRef} className="flex flex-1 flex-col gap-3 overflow-y-auto p-4">
                                {messages.map((message) => (
                                    <div
                                        key={message.id}
                                        className={cn(
                                            'flex flex-col gap-1',
                                            message.role === 'user' ? 'items-end' : 'items-start',
                                        )}
                                    >
                                        <span className="text-xs text-muted-foreground">
                                            {roleLabels[message.role]}
                                        </span>
                                        <div
                                            className={cn(
                                                'max-w-[80%] whitespace-pre-wrap rounded-lg px-3 py-2 text-sm',
                                                message.role === 'user'
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'bg-muted',
                                            )}
                                        >
                                            {message.content}
                                        </div>
                                    </div>
                                ))}
                                {messages.length === 0 && (
                                    <p className="text-sm text-muted-foreground">依頼を送ると Hermes が分解します</p>
                                )}
                            </Card>

                            {/* 入力 */}
                            <form onSubmit={submit} className="flex gap-2">
                                <Input
                                    value={data.content}
                                    onChange={(e) => setData('content', e.target.value)}
                                    placeholder="開発依頼を入力（例: app-server と frontend の型をSwaggerに合わせて直して）"
                                    disabled={processing}
                                />
                                <Button type="submit" disabled={processing || !data.content.trim()} className="gap-2">
                                    <Send className="size-4" /> 送信
                                </Button>
                            </form>
                        </>
                    )}
                </div>
            </div>
        </>
    );
}

ChatIndex.layout = {
    breadcrumbs: [{ title: 'Chat', href: '/chat' }],
};
