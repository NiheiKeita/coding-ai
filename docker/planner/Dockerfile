# Hermes 判断役（Planner）イメージ
# 依頼をタスク配列(JSON)に分解する。GitHub には触らない（--network none で起動される）。
FROM hermes/base:latest

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
