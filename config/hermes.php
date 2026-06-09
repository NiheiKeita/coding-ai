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

        // ~/.claude（サブスク認証）のホスト側パス。
        // Linux/WSL では配下の .credentials.json を直接読む。
        'claude_home' => env('HERMES_CLAUDE_HOME', env('HOME').'/.claude'),

        // macOS で認証トークンが保存される Keychain のサービス名。
        // Linux/WSL では使用しない（.credentials.json を直接読む）。
        'claude_keychain_service' => env('HERMES_CLAUDE_KEYCHAIN_SERVICE', 'Claude Code-credentials'),

        // AI コンテナの --network 値。
        // 判断役/実装役は claude が Anthropic API に通信するためネットワークが必要。
        // 既定（null）は --network を付けず default bridge を使う。
        // 将来的に Anthropic API のみ許可するカスタムネットワーク名をここに指定して egress を絞る。
        // セキュリティの肝は「GitHub 等のトークンを渡さないこと」であり、ネットワーク全遮断ではない。
        'ai_network' => env('HERMES_AI_NETWORK'),

        // 各コンテナのタイムアウト（秒）
        'planner_timeout' => (int) env('HERMES_PLANNER_TIMEOUT', 180),
        'prepare_timeout' => (int) env('HERMES_PREPARE_TIMEOUT', 600),
        'coder_timeout' => (int) env('HERMES_CODER_TIMEOUT', 1800),

        // リソース上限
        'memory' => env('HERMES_DOCKER_MEMORY', '2g'),
        'cpus' => env('HERMES_DOCKER_CPUS', '2'),
    ],

    /*
    |--------------------------------------------------------------------------
    | ホスト側パス（Phase 2）
    |--------------------------------------------------------------------------
    | repos: 参照リポジトリの本体置き場（/repos/{name}）
    | work:  タスクごとの使い捨て作業フォルダ（/tmp/work-{taskId} 相当）
    */
    'paths' => [
        'repos' => env('HERMES_REPOS_PATH', storage_path('app/repos')),
        'work' => env('HERMES_WORK_PATH', storage_path('app/work')),
    ],

    /*
    |--------------------------------------------------------------------------
    | git commit 設定（実装コンテナでの commit 作者）
    |--------------------------------------------------------------------------
    */
    'git' => [
        'user_name' => env('HERMES_GIT_USER_NAME', 'Hermes Bot'),
        'user_email' => env('HERMES_GIT_USER_EMAIL', 'hermes@example.com'),
        'branch_prefix' => env('HERMES_BRANCH_PREFIX', 'feature/hermes-'),
    ],

    /*
    |--------------------------------------------------------------------------
    | トークン（準備コンテナにのみ env で注入。AI コンテナには渡さない）
    |--------------------------------------------------------------------------
    | composer/npm install で private 依存を解決するために使う。
    | public/ローカルのみのリポジトリでは未設定でよい。
    */
    'tokens' => [
        'github' => env('HERMES_GITHUB_TOKEN'),
        'composer_auth' => env('HERMES_COMPOSER_AUTH'),
        'npm_token' => env('HERMES_NPM_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | リトライ上限
    |--------------------------------------------------------------------------
    */
    'max_retries' => (int) env('HERMES_MAX_RETRIES', 2),

];
