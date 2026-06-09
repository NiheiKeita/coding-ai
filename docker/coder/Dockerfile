# Hermes 実装役（Coder）イメージ — Phase 2 で本実装
# claude でコード修正 / test・lint / git add・commit を行う。
# GitHub/composer/npm トークンは一切持たない（push は Worker 側が担当）。
# claude が Anthropic API に通信するためネットワークは有効。
FROM hermes/base:latest

# テスト/lint 実行のため PHP + Composer も同梱（リポジトリにより使用）
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        php-cli php-mbstring php-xml php-curl php-zip unzip \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && rm -rf /var/lib/apt/lists/*

# Phase 2: claude 実行 → 修正 → test/lint → add → commit → /work/.hermes/pr.md 書き出し。
# push はしない（トークンを持たない）。
CMD ["bash", "-c", "echo 'coder container: implemented in Phase 2' >&2; exit 1"]
