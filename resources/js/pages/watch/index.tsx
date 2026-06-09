import { Head, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';

type TaskStatus = 'queued' | 'running' | 'completed' | 'failed';

interface TaskLog {
    stream: 'stdout' | 'stderr' | 'system';
    content: string;
    created_at: string | null;
}

interface WatchTask {
    id: number;
    title: string;
    repository: string | null;
    status: TaskStatus;
    retry_count: number;
    branch_name: string | null;
    pr_number: number | null;
    pr_url: string | null;
    error_message: string | null;
    started_at: string | null;
    completed_at: string | null;
    logs: TaskLog[];
}

interface Props {
    tasks: WatchTask[];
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

const logColor: Record<TaskLog['stream'], string> = {
    stdout: 'text-neutral-700 dark:text-neutral-300',
    stderr: 'text-red-600 dark:text-red-400',
    system: 'text-blue-600 dark:text-blue-400',
};

export default function WatchIndex({ tasks }: Props) {
    // 5秒ポーリングでタスク状態・ログを最新化
    useEffect(() => {
        const timer = setInterval(() => {
            router.reload({ only: ['tasks'] });
        }, 5000);

        return () => clearInterval(timer);
    }, []);

    const running = tasks.filter((t) => t.status === 'running').length;

    return (
        <>
            <Head title="Watch" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-y-auto p-4">
                <div className="flex items-center gap-3">
                    <h1 className="text-lg font-semibold">稼働状況</h1>
                    <Badge variant="outline">実行中 {running}</Badge>
                    <Badge variant="outline">表示 {tasks.length} 件</Badge>
                    <span className="text-xs text-muted-foreground">5秒ごとに自動更新</span>
                </div>

                {tasks.length === 0 && (
                    <Card className="flex flex-1 items-center justify-center text-muted-foreground">
                        まだタスクがありません
                    </Card>
                )}

                {tasks.map((task) => (
                    <Card key={task.id} className="flex flex-col gap-3 p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex min-w-0 items-center gap-2">
                                <Badge variant="outline">{task.repository ?? '未特定'}</Badge>
                                <span className="truncate font-medium">{task.title}</span>
                                {task.retry_count > 0 && (
                                    <span className="text-xs text-muted-foreground">retry {task.retry_count}</span>
                                )}
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                {task.pr_url && (
                                    <a
                                        href={task.pr_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-sm text-blue-600 hover:underline"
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

                        {task.branch_name && (
                            <p className="text-xs text-muted-foreground">branch: {task.branch_name}</p>
                        )}
                        {task.error_message && (
                            <p className="text-xs text-red-600">{task.error_message}</p>
                        )}

                        {task.logs.length > 0 && (
                            <pre className="max-h-64 overflow-y-auto rounded-md bg-muted p-3 text-xs leading-relaxed">
                                {task.logs.map((log, i) => (
                                    <div key={i} className={logColor[log.stream]}>
                                        {log.content.replace(/\n$/, '')}
                                    </div>
                                ))}
                            </pre>
                        )}
                    </Card>
                ))}
            </div>
        </>
    );
}

WatchIndex.layout = {
    breadcrumbs: [{ title: 'Watch', href: '/watch' }],
};
