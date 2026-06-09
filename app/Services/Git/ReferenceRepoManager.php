<?php

namespace App\Services\Git;

use App\Models\Repository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * 参照リポジトリ（/repos/{name}）を管理する。Worker（トークンあり）側で実行。
 *
 * タスク開始時に最新化し、準備コンテナが `git clone --local` で高速コピー（ハードリンク）する。
 * GitHub への通信（clone / fetch）は Worker のここだけが担当する。
 */
class ReferenceRepoManager
{
    public function __construct(
        private readonly string $reposPath,
        private readonly ?string $githubToken = null,
    ) {}

    /**
     * 参照リポジトリのホスト側パス。
     */
    public function path(Repository $repository): string
    {
        return rtrim($this->reposPath, '/').'/'.$repository->name;
    }

    /**
     * 参照リポジトリを最新化する（無ければ clone、あれば fetch）。
     */
    public function sync(Repository $repository): string
    {
        $path = $this->path($repository);
        File::ensureDirectoryExists($this->reposPath);

        if (File::isDirectory($path.'/.git')) {
            $this->run([
                'git', '-C', $path, '-c', 'safe.directory='.$path,
                'fetch', '--prune', 'origin',
            ], "fetch {$repository->name}");
        } else {
            $this->run([
                'git', 'clone', $this->cloneUrl($repository), $path,
            ], "clone {$repository->name}");
        }

        return $path;
    }

    /**
     * clone 用 URL を組み立てる。https の GitHub URL でトークンがあれば埋め込む。
     */
    private function cloneUrl(Repository $repository): string
    {
        $url = $repository->git_url;

        if ($this->githubToken && str_starts_with($url, 'https://github.com/')) {
            return str_replace(
                'https://github.com/',
                "https://x-access-token:{$this->githubToken}@github.com/",
                $url
            );
        }

        return $url;
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command, string $label): void
    {
        $result = Process::timeout(600)->run($command);

        if ($result->failed()) {
            throw new RuntimeException(
                "参照リポジトリの{$label}に失敗: ".trim($result->errorOutput() ?: $result->output())
            );
        }
    }
}
