<?php

namespace App\Services\Planner;

/**
 * 判断役が出力した1タスクを表す DTO。
 */
class PlannedTask
{
    public function __construct(
        public readonly string $repository,
        public readonly string $title,
        public readonly string $prompt,
    ) {}
}
