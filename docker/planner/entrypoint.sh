#!/usr/bin/env bash
# 判断役エントリポイント。
# /input（:ro マウント）の prompt.txt を読み、claude に渡してタスク配列(JSON)を stdout に出す。
# /input/.credentials.json があれば Claude サブスク認証として $HOME/.claude へ展開する。
set -euo pipefail

PROMPT_FILE="/input/prompt.txt"
CRED_FILE="/input/.credentials.json"

if [[ ! -f "${PROMPT_FILE}" ]]; then
    echo "prompt file not found: ${PROMPT_FILE}" >&2
    exit 1
fi

# Claude サブスク認証を書き込み可能な $HOME/.claude へ配置する（:ro マウントを汚さない）。
if [[ -f "${CRED_FILE}" ]]; then
    mkdir -p "${HOME}/.claude"
    cp "${CRED_FILE}" "${HOME}/.claude/.credentials.json"
    chmod 600 "${HOME}/.claude/.credentials.json"
fi

# claude を非対話・権限スキップで実行。stdout はそのまま結果(JSON)になる。
claude -p "$(cat "${PROMPT_FILE}")" --dangerously-skip-permissions
