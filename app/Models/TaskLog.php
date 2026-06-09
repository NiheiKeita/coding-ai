<?php

namespace App\Models;

use App\Enums\LogStream;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['task_id', 'stream', 'content'])]
class TaskLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'stream' => LogStream::class,
        ];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
