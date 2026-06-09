<?php

namespace App\Services\Workspace;

use App\Models\Task;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * タスクごとの使い捨て作業フォルダ（/work）を管理する。
 *
 * コンテナ（node, uid 1000）が書き込めるよう 0777 で用意する。
 * commit 検証など git 参照系は Worker（ホスト）側で行う。
 */
class WorkspaceManager
{
    public function __construct(
        private readonly string $workPath,
    ) {}

    public function path(Task $task): string
    {
        return rtrim($this->workPath, '/').'/'.$task->id;
    }

    /**
     * 空の作業フォルダを用意する（既存があれば作り直す）。
     */
    public function create(Task $task): string
    {
        $path = $this->path($task);

        if (File::isDirectory($path)) {
            File::deleteDirectory($path);
        }

        File::ensureDirectoryExists($path);
        // コンテナ内 node ユーザーが書き込めるように
        @chmod($path, 0777);

        return $path;
    }

    /**
     * 参照リポジトリから作業フォルダへ clone --local（高速・ハードリンク）し、
     * 作業ブランチを作成する。ホスト側で実行する（repos と work は同一 FS のためリンク可能。
     * コンテナ内では別ボリュームになりクロスデバイスでリンク不可）。
     */
    public function cloneAndBranch(Task $task, string $referencePath, string $branch): void
    {
        $work = $this->path($task);
        $git = config('hermes.git');

        $this->git(['git', 'clone', '--local', $referencePath, $work], 'clone --local');
        $this->git(['git', '-C', $work, '-c', 'safe.directory='.$work, 'checkout', '-b', $branch], 'checkout -b');
        $this->git(['git', '-C', $work, '-c', 'safe.directory='.$work, 'config', 'user.name', $git['user_name']], 'config name');
        $this->git(['git', '-C', $work, '-c', 'safe.directory='.$work, 'config', 'user.email', $git['user_email']], 'config email');
    }

    /**
     * @param  list<string>  $command
     */
    private function git(array $command, string $label): void
    {
        $result = Process::timeout(600)->run($command);

        if ($result->failed()) {
            throw new \RuntimeException("ワークスペースの{$label}に失敗: ".trim($result->errorOutput() ?: $result->output()));
        }
    }

    /**
     * .hermes ディレクトリにファイルを書き出す（プロンプト・認証など）。
     */
    public function putHermesFile(Task $task, string $name, string $contents, ?int $mode = null): string
    {
        $dir = $this->path($task).'/.hermes';
        File::ensureDirectoryExists($dir);
        @chmod($dir, 0777);

        $file = $dir.'/'.$name;
        File::put($file, $contents);

        if ($mode !== null) {
            @chmod($file, $mode);
        }

        return $file;
    }

    /**
     * 現在の HEAD コミット SHA を返す（dubious ownership 回避済み）。
     */
    public function headSha(Task $task): ?string
    {
        $path = $this->path($task);

        $result = Process::run([
            'git', '-C', $path, '-c', 'safe.directory='.$path,
            'rev-parse', 'HEAD',
        ]);

        return $result->successful() ? trim($result->output()) : null;
    }

    /**
     * pr.md の中身を読む（無ければ null）。
     */
    public function readPrMarkdown(Task $task): ?string
    {
        $file = $this->path($task).'/.hermes/pr.md';

        return File::exists($file) ? File::get($file) : null;
    }

    public function cleanup(Task $task): void
    {
        File::deleteDirectory($this->path($task));
    }
}
