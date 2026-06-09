<?php

namespace App\Services\Docker;

/**
 * コンテナ実行結果を表す値オブジェクト。
 */
class ContainerResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $stdout,
        public readonly string $stderr,
    ) {}

    public function successful(): bool
    {
        return $this->exitCode === 0;
    }

    public function failed(): bool
    {
        return ! $this->successful();
    }
}
