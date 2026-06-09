import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface Repository {
    id: number;
    name: string;
    git_url: string;
    default_branch: string;
    description: string | null;
}

interface Props {
    repositories: Repository[];
}

export default function RepositoriesIndex({ repositories }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        git_url: '',
        default_branch: 'main',
        description: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/repositories', {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const remove = (repository: Repository) => {
        if (confirm(`「${repository.name}」を削除しますか？`)) {
            router.delete(`/repositories/${repository.id}`, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Repositories" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {/* 登録フォーム */}
                <Card className="p-4">
                    <h2 className="mb-3 text-sm font-semibold text-muted-foreground">リポジトリを登録</h2>
                    <form onSubmit={submit} className="grid gap-3 md:grid-cols-2">
                        <div className="grid gap-1">
                            <Label htmlFor="name">名前</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder="app-server"
                            />
                            {errors.name && <p className="text-xs text-red-600">{errors.name}</p>}
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="git_url">Git URL</Label>
                            <Input
                                id="git_url"
                                value={data.git_url}
                                onChange={(e) => setData('git_url', e.target.value)}
                                placeholder="git@github.com:example/app-server.git"
                            />
                            {errors.git_url && <p className="text-xs text-red-600">{errors.git_url}</p>}
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="default_branch">デフォルトブランチ</Label>
                            <Input
                                id="default_branch"
                                value={data.default_branch}
                                onChange={(e) => setData('default_branch', e.target.value)}
                            />
                            {errors.default_branch && (
                                <p className="text-xs text-red-600">{errors.default_branch}</p>
                            )}
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="description">説明（判断役がリポジトリ特定に使用）</Label>
                            <Input
                                id="description"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                placeholder="バックエンドAPIサーバー（Laravel）"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <Button type="submit" disabled={processing}>
                                登録
                            </Button>
                        </div>
                    </form>
                </Card>

                {/* 一覧 */}
                <Card className="flex flex-1 flex-col gap-2 p-4">
                    <h2 className="text-sm font-semibold text-muted-foreground">
                        登録済みリポジトリ（{repositories.length}）
                    </h2>
                    <div className="flex flex-col gap-2">
                        {repositories.map((repository) => (
                            <div
                                key={repository.id}
                                className="flex items-start justify-between gap-4 rounded-md border p-3"
                            >
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2">
                                        <span className="font-medium">{repository.name}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {repository.default_branch}
                                        </span>
                                    </div>
                                    <p className="truncate text-xs text-muted-foreground">{repository.git_url}</p>
                                    {repository.description && (
                                        <p className="mt-1 text-sm text-muted-foreground">{repository.description}</p>
                                    )}
                                </div>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => remove(repository)}
                                    aria-label="削除"
                                >
                                    <Trash2 className="size-4 text-red-600" />
                                </Button>
                            </div>
                        ))}
                        {repositories.length === 0 && (
                            <p className="text-sm text-muted-foreground">まだリポジトリが登録されていません</p>
                        )}
                    </div>
                </Card>
            </div>
        </>
    );
}

RepositoriesIndex.layout = {
    breadcrumbs: [{ title: 'Repositories', href: '/repositories' }],
};
