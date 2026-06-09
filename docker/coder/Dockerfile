# Hermes 実装役（Coder）イメージ
# claude でコード修正 / test・lint / git add・commit を行い、/work/.hermes/pr.md を書き出す。
# GitHub/composer/npm トークンは一切持たない（push は Worker 側が担当）。
# claude の --dangerously-skip-permissions は root 不可のため非 root(node) で実行する。
FROM hermes/base:latest

USER root

# テスト/lint 実行のため PHP + Composer も同梱（リポジトリにより使用）
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl php-cli php-mbstring php-xml php-curl php-zip unzip \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && rm -rf /var/lib/apt/lists/*

COPY --chmod=755 entrypoint.sh /usr/local/bin/entrypoint.sh

USER node

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
