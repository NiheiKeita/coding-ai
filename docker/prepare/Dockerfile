# Hermes 準備（Prepare）イメージ
# ワークスペースを用意する。GitHub/composer/npm トークンを持つ唯一の AI 外コンテナ。
# 参照リポジトリから git clone --local（高速・ハードリンク）→ ブランチ作成 → composer/npm install。
# claude は実行しないため root で動作してよい（最後に /work を node(1000) へ chown する）。
FROM hermes/base:latest

USER root

# PHP + Composer（依存インストール用）
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl php-cli php-mbstring php-xml php-curl php-zip unzip \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && rm -rf /var/lib/apt/lists/*

COPY --chmod=755 entrypoint.sh /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
