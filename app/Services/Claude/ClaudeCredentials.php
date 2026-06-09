<?php

namespace App\Services\Claude;

use Illuminate\Support\Facades\Process;

/**
 * Claude Code のサブスク認証情報（.credentials.json の中身）を
 * プラットフォーム差を吸収して解決する。
 *
 * - Linux / WSL: ~/.claude/.credentials.json をファイルから読む。
 * - macOS:       認証トークンが Keychain に保存されるため、
 *                `security find-generic-password` で取り出す。
 *
 * AI コンテナには GitHub 等のトークンは渡さないが、Claude サブスク認証だけは
 * 例外として渡す（被害範囲が Claude アカウントに閉じるため）。
 */
class ClaudeCredentials
{
    public function __construct(
        private readonly string $claudeHome,
        private readonly string $keychainService,
    ) {}

    /**
     * 認証情報(JSON 文字列)を返す。解決できなければ null。
     */
    public function resolve(): ?string
    {
        return PHP_OS_FAMILY === 'Darwin'
            ? $this->fromKeychain()
            : $this->fromFile();
    }

    /**
     * Linux / WSL: ~/.claude/.credentials.json を読む。
     */
    private function fromFile(): ?string
    {
        $path = rtrim($this->claudeHome, '/').'/.credentials.json';

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $this->isValidJson($contents) ? $contents : null;
    }

    /**
     * macOS: Keychain から認証トークンを取り出す。
     *
     * 初回はキーチェーンアクセスの許可ダイアログが出ることがある（「常に許可」を選ぶ）。
     */
    private function fromKeychain(): ?string
    {
        $result = Process::run([
            'security', 'find-generic-password',
            '-s', $this->keychainService,
            '-a', get_current_user(),
            '-w',
        ]);

        if ($result->failed()) {
            return null;
        }

        $contents = trim($result->output());

        return $this->isValidJson($contents) ? $contents : null;
    }

    private function isValidJson(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
