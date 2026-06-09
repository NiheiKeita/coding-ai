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

# claude は --dangerously-skip-permissions を root で使えないため、非 root ユーザーで実行する。
# node:20 イメージに同梱の node ユーザー（uid 1000）を再利用する。
# claude は $HOME/.claude（認証）と $HOME/.claude.json（設定）を読む。
# Worker は ~/.claude を /home/node/.claude へ :ro マウントする。
USER node
ENV HOME=/home/node
WORKDIR /home/node
