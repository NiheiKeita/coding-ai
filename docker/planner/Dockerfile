# Hermes 判断役（Planner）イメージ
# 依頼をタスク配列(JSON)に分解する。
# GitHub/composer/npm トークンは一切渡されない。claude が Anthropic API に通信するため
# ネットワークは有効（将来 Anthropic API のみ許可するネットワークに絞る想定）。
FROM hermes/base:latest

# entrypoint の配置は root が必要（ベースは USER node のため一時的に切り替える）
USER root
COPY --chmod=755 entrypoint.sh /usr/local/bin/entrypoint.sh
USER node

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
