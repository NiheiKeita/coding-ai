<?php

return [

    /*
    |--------------------------------------------------------------------------
    | タスク実行フラグ
    |--------------------------------------------------------------------------
    | Phase 1 では false。判断役による分解と Task 生成のみを行い、
    | ProcessTaskJob（準備→実装→push→PR）は実行しない。
    | Phase 2 で true に切り替える。
    */
    'execute_tasks' => (bool) env('HERMES_EXECUTE_TASKS', false),

    /*
    |--------------------------------------------------------------------------
    | 同時実行上限
    |--------------------------------------------------------------------------
    | Claude サブスクのレート制限を保護するための同時実行コンテナ数の上限。
    */
    'max_concurrent_tasks' => (int) env('HERMES_MAX_CONCURRENT_TASKS', 2),

    /*
    |--------------------------------------------------------------------------
    | 判断役に渡す直近会話履歴の件数
    |--------------------------------------------------------------------------
    */
    'planner_history_limit' => (int) env('HERMES_PLANNER_HISTORY_LIMIT', 10),

    /*
    |--------------------------------------------------------------------------
    | フォールバック先リポジトリ名
    |--------------------------------------------------------------------------
    | 分解失敗時に丸ごと1タスクにする際の対象リポジトリ名。
    | null の場合は repository_id = null のタスクを作成する。
    */
    'default_repository' => env('HERMES_DEFAULT_REPOSITORY'),

    /*
    |--------------------------------------------------------------------------
    | Docker イメージタグ
    |--------------------------------------------------------------------------
    */
    'images' => [
        'planner' => env('HERMES_IMAGE_PLANNER', 'hermes/planner:latest'),
        'prepare' => env('HERMES_IMAGE_PREPARE', 'hermes/prepare:latest'),
        'coder' => env('HERMES_IMAGE_CODER', 'hermes/coder:latest'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Docker 実行設定
    |--------------------------------------------------------------------------
    */
    'docker' => [
        // docker 実行バイナリ
        'binary' => env('HERMES_DOCKER_BINARY', 'docker'),

        // ~/.claude（サブスク認証）をマウントするホスト側パス
        'claude_home' => env('HERMES_CLAUDE_HOME', env('HOME').'/.claude'),

        // コンテナ内のマウント先（claude CLI が $HOME/.claude を読む）
        'claude_mount_target' => env('HERMES_CLAUDE_MOUNT_TARGET', '/root/.claude'),

        // 判断役コンテナのタイムアウト（秒）
        'planner_timeout' => (int) env('HERMES_PLANNER_TIMEOUT', 180),

        // リソース上限
        'memory' => env('HERMES_DOCKER_MEMORY', '2g'),
        'cpus' => env('HERMES_DOCKER_CPUS', '2'),
    ],

    /*
    |--------------------------------------------------------------------------
    | リトライ上限
    |--------------------------------------------------------------------------
    */
    'max_retries' => (int) env('HERMES_MAX_RETRIES', 2),

];
