#!/usr/bin/env bash
# 実装コンテナ。/work（git リポジトリ・作業ブランチ作成済み）で claude を実行し、
# コード修正 → test/lint → git add → commit → /work/.hermes/pr.md 書き出しを行う。
# push はしない（GitHub トークンを持たない）。
# 環境変数:
#   HERMES_GIT_USER_NAME / HERMES_GIT_USER_EMAIL   commit 作者
set -euo pipefail

WORK="/work"
PROMPT_FILE="${WORK}/.hermes/prompt.txt"
CRED_FILE="${WORK}/.hermes/.credentials.json"

if [[ ! -f "${PROMPT_FILE}" ]]; then
    echo "prompt file not found: ${PROMPT_FILE}" >&2
    exit 1
fi

# Claude サブスク認証を書き込み可能な $HOME/.claude へ配置する
if [[ -f "${CRED_FILE}" ]]; then
    mkdir -p "${HOME}/.claude"
    cp "${CRED_FILE}" "${HOME}/.claude/.credentials.json"
    chmod 600 "${HOME}/.claude/.credentials.json"
fi

git config --global --add safe.directory '*'
cd "${WORK}"
git config user.name "${HERMES_GIT_USER_NAME:-Hermes Bot}"
git config user.email "${HERMES_GIT_USER_EMAIL:-hermes@example.com}"

# claude を非対話・権限スキップで実行。プロンプトに「修正→test/lint→add→commit→pr.md」を明記。
claude -p "$(cat "${PROMPT_FILE}")" --dangerously-skip-permissions

echo "==> coder done"
