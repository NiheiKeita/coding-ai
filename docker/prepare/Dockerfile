# Hermes 準備（Prepare）イメージ — Phase 2 で本実装
# ワークスペースを用意する。GitHub/composer/npm トークンを持つ唯一の AI 外コンテナ。
# 参照リポジトリから git clone --local → ブランチ作成 → composer/npm install。
FROM hermes/base:latest

# PHP + Composer（依存インストール用）
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        php-cli php-mbstring php-xml php-curl php-zip unzip \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && rm -rf /var/lib/apt/lists/*

# Phase 2: clone/branch/install を行う entrypoint をここに追加する。
# トークンは docker run 時に --env で注入し、イメージには焼き込まない。
CMD ["bash", "-c", "echo 'prepare container: implemented in Phase 2' >&2; exit 1"]
