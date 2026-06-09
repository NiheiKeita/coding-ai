<?php

namespace App\Services\Docker;

/**
 * Docker のボリュームマウント1件を表す値オブジェクト。
 */
class Mount
{
    public function __construct(
        public readonly string $host,
        public readonly string $container,
        public readonly bool $readOnly = false,
    ) {}

    /**
     * `docker run -v` の引数値（host:container[:ro]）を返す。
     */
    public function toArgument(): string
    {
        $value = "{$this->host}:{$this->container}";

        if ($this->readOnly) {
            $value .= ':ro';
        }

        return $value;
    }
}
