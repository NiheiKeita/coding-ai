<?php

namespace App\Services\Task;

use App\Models\Task;
use App\Services\Docker\DockerRunSpec;
use App\Services\Docker\Mount;

/**
 * 準備（Prepare）/ 実装（Coder）コンテナの DockerRunSpec を組み立てる。
 *
 * セキュリティ不変条件:
 *  - 準備コンテナ: トークンあり（composer/npm install 用）。
 *  - 実装コンテナ: GitHub/composer/npm トークンを一切渡さない。
 */
class ContainerSpecFactory
{
    /**
     * 準備コンテナ。作業フォルダ（clone/branch 済み）を rw でマウントし install を実行。
     * トークンは composer/npm install のために env で注入する。
     */
    public function prepare(Task $task, string $workPath): DockerRunSpec
    {
        $docker = config('hermes.docker');
        $tokens = config('hermes.tokens');

        $env = array_filter([
            'GITHUB_TOKEN' => $tokens['github'],
            'COMPOSER_AUTH' => $tokens['composer_auth'],
            'NPM_TOKEN' => $tokens['npm_token'],
        ], fn ($v) => $v !== null && $v !== '');

        return new DockerRunSpec(
            image: config('hermes.images.prepare'),
            name: "hermes-prepare-{$task->id}",
            mounts: [
                new Mount($workPath, '/work'),
            ],
            env: $env,
            network: null, // composer/npm レジストリへの通信が必要（default bridge）
            memory: $docker['memory'],
            cpus: $docker['cpus'],
            timeout: $docker['prepare_timeout'],
        );
    }

    /**
     * 実装コンテナ。作業フォルダのみ rw マウント。トークンは一切渡さない。
     */
    public function coder(Task $task, string $workPath): DockerRunSpec
    {
        $docker = config('hermes.docker');
        $git = config('hermes.git');

        return new DockerRunSpec(
            image: config('hermes.images.coder'),
            name: "hermes-coder-{$task->id}",
            mounts: [
                new Mount($workPath, '/work'),
            ],
            env: [
                'HERMES_GIT_USER_NAME' => $git['user_name'],
                'HERMES_GIT_USER_EMAIL' => $git['user_email'],
            ],
            network: $docker['ai_network'], // claude が Anthropic API に通信
            memory: $docker['memory'],
            cpus: $docker['cpus'],
            timeout: $docker['coder_timeout'],
        );
    }
}
