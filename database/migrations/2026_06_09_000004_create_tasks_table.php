<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            // フォールバック（リポジトリ未特定）を許容するため nullable
            $table->foreignId('repository_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('batch_id'); // 同一依頼から生まれたタスクの束
            $table->string('title');
            $table->string('status')->default('queued'); // App\Enums\TaskStatus
            $table->text('prompt'); // 実装役へ渡す有効プロンプト（リトライ時に追記）
            $table->string('branch_name')->nullable();
            $table->string('container_id')->nullable();
            $table->unsignedInteger('pr_number')->nullable();
            $table->string('pr_url')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('batch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
