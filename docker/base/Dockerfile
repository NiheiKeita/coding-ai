# Hermes 共通ベースイメージ
# git + Claude Code CLI を同梱する。Planner / Coder がこれを継承する。
FROM node:20-bookworm-slim

# git と基本ツール
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        ca-certificates \
        jq \
    && rm -rf /var/lib/apt/lists/*

# Claude Code CLI（サブスク認証で動作。APIキーは使わない）
# CLI は `claude` として呼び出す。
RUN npm install -g @anthropic-ai/claude-code

# claude は $HOME/.claude を読む。root 実行なので /root/.claude にマウントする。
ENV HOME=/root

WORKDIR /work
