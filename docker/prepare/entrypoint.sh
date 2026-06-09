#!/usr/bin/env bash
# 準備コンテナ。/work（ホスト側で clone --local + ブランチ作成済み）で
# composer/npm install を実行する。clone/branch は Worker がホスト側で行う
# （別ボリューム間ではハードリンク不可のため）。
# 環境変数:
#   GITHUB_TOKEN / COMPOSER_AUTH / NPM_TOKEN   依存解決用（任意）
set -euo pipefail

WORK="/work"
cd "${WORK}"

git config --global --add safe.directory '*'

# private 依存解決用トークン（任意）
if [[ -n "${GITHUB_TOKEN:-}" ]]; then
    git config --global url."https://x-access-token:${GITHUB_TOKEN}@github.com/".insteadOf "https://github.com/"
fi
if [[ -n "${COMPOSER_AUTH:-}" ]]; then
    export COMPOSER_AUTH
fi

if [[ -f composer.json ]]; then
    echo "==> composer install"
    composer install --no-interaction --no-progress --prefer-dist || echo "composer install failed (continuing)" >&2
fi

if [[ -f package.json ]]; then
    echo "==> npm install"
    if [[ -n "${NPM_TOKEN:-}" ]]; then
        echo "//registry.npmjs.org/:_authToken=${NPM_TOKEN}" > "${WORK}/.npmrc"
    fi
    npm install --no-audit --no-fund || echo "npm install failed (continuing)" >&2
fi

# 実装コンテナ(node, uid 1000)が編集できるよう所有権を移す。
# Linux では必要。macOS Docker Desktop(VirtioFS) では root でも host 所有ファイルを
# chown できずエラーになるが、その環境ではマウントが任意 uid で書き込み可のため無害。
# よって best-effort（失敗しても続行）とする。
chown -R 1000:1000 "${WORK}" 2>/dev/null || echo "chown skipped (non-Linux mount)" >&2

echo "==> prepare done"
