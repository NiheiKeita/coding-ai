<?php

namespace App\Services\Docker;

use Closure;
use Illuminate\Support\Facades\Process;

/**
 * PHP から `docker run` を安全に実行するラッパー。
 *
 * Laravel Process ファサードを使用し、コマンドは配列で渡す（シェル不使用）。
 * テストでは Process::fake() で差し替え可能。
 */
class DockerRunner
{
    public function __construct(
        private readonly string $binary = 'docker',
    ) {}

    /**
     * フォアグラウンドで同期実行し、結果を返す。
     *
     * 判断役のように stdout 自体が結果になるケース向け。
     */
    public function runSync(DockerRunSpec $spec): ContainerResult
    {
        $result = Process::timeout($spec->timeout)
            ->run([$this->binary, ...$spec->toArguments()]);

        return new ContainerResult(
            exitCode: $result->exitCode() ?? 1,
            stdout: $result->output(),
            stderr: $result->errorOutput(),
        );
    }

    /**
     * 出力をストリーミングしながら実行する。
     *
     * 実装役のように長時間動きログを逐次保存したいケース向け（Phase 2/3）。
     *
     * @param  Closure(string $type, string $chunk): void  $onOutput
     */
    public function runStreaming(DockerRunSpec $spec, Closure $onOutput): ContainerResult
    {
        $stdout = '';
        $stderr = '';

        $result = Process::timeout($spec->timeout)->run(
            [$this->binary, ...$spec->toArguments()],
            function (string $type, string $chunk) use (&$stdout, &$stderr, $onOutput) {
                if ($type === 'out') {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                }

                $onOutput($type, $chunk);
            }
        );

        return new ContainerResult(
            exitCode: $result->exitCode() ?? 1,
            stdout: $stdout,
            stderr: $stderr,
        );
    }

    /**
     * 名前指定でコンテナを強制停止・削除する（タイムアウト時の後始末用、Phase 3）。
     */
    public function kill(string $containerName): void
    {
        Process::run([$this->binary, 'rm', '-f', $containerName]);
    }
}
