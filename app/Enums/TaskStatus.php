<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * 終端状態（これ以上遷移しない）か。
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Failed], true);
    }

    /**
     * UI 表示用のラベル。
     */
    public function label(): string
    {
        return match ($this) {
            self::Queued => '待機中',
            self::Running => '実行中',
            self::Completed => '完了',
            self::Failed => '失敗',
        };
    }

    /**
     * UI バッジ用の色。
     */
    public function color(): string
    {
        return match ($this) {
            self::Queued => 'gray',
            self::Running => 'blue',
            self::Completed => 'green',
            self::Failed => 'red',
        };
    }
}
