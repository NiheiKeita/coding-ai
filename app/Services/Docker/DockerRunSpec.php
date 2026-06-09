<?php

namespace App\Services\Docker;

/**
 * `docker run` の実行仕様を表す値オブジェクト。
 *
 * シェルを介さず配列引数として渡すため、コマンドインジェクションを防げる。
 */
class DockerRunSpec
{
    /**
     * @param  string  $image  イメージタグ
     * @param  string  $name  コンテナ名（--name）
     * @param  list<Mount>  $mounts  ボリュームマウント
     * @param  array<string, string>  $env  環境変数
     * @param  string|null  $network  --network（"none" でネットワーク遮断）
     * @param  list<string>  $command  イメージへ渡すコマンド引数（エントリポイント上書きなし）
     * @param  string|null  $memory  --memory（例 "2g"）
     * @param  string|null  $cpus  --cpus（例 "2"）
     * @param  int  $timeout  ホスト側タイムアウト（秒）
     */
    public function __construct(
        public readonly string $image,
        public readonly string $name,
        public readonly array $mounts = [],
        public readonly array $env = [],
        public readonly ?string $network = null,
        public readonly array $command = [],
        public readonly ?string $memory = null,
        public readonly ?string $cpus = null,
        public readonly int $timeout = 300,
    ) {}

    /**
     * `docker run` のフル引数配列を組み立てる（先頭の docker バイナリは含まない）。
     *
     * @return list<string>
     */
    public function toArguments(): array
    {
        $args = ['run', '--rm', '--name', $this->name];

        if ($this->network !== null) {
            $args[] = '--network';
            $args[] = $this->network;
        }

        foreach ($this->mounts as $mount) {
            $args[] = '-v';
            $args[] = $mount->toArgument();
        }

        foreach ($this->env as $key => $value) {
            $args[] = '--env';
            $args[] = "{$key}={$value}";
        }

        if ($this->memory !== null) {
            $args[] = '--memory';
            $args[] = $this->memory;
        }

        if ($this->cpus !== null) {
            $args[] = '--cpus';
            $args[] = $this->cpus;
        }

        $args[] = $this->image;

        foreach ($this->command as $part) {
            $args[] = $part;
        }

        return $args;
    }
}
