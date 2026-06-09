#!/usr/bin/env bash
# 判断役エントリポイント。
# /input/prompt.txt（:ro マウント）を読み、claude に渡してタスク配列(JSON)を stdout に出す。
set -euo pipefail

PROMPT_FILE="/input/prompt.txt"

if [[ ! -f "${PROMPT_FILE}" ]]; then
    echo "prompt file not found: ${PROMPT_FILE}" >&2
    exit 1
fi

# claude を非対話・権限スキップで実行。stdout はそのまま結果(JSON)になる。
claude -p "$(cat "${PROMPT_FILE}")" --dangerously-skip-permissions
