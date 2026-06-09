#!/usr/bin/env bash
# Hermes の Docker イメージをビルドする。
# Worker はこれらのプレビルドイメージを config/hermes.php のタグで参照する。
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "==> building hermes/base"
docker build -t hermes/base:latest "${DIR}/base"

echo "==> building hermes/planner"
docker build -t hermes/planner:latest "${DIR}/planner"

# Phase 2 で有効化する:
# echo "==> building hermes/prepare"
# docker build -t hermes/prepare:latest "${DIR}/prepare"
# echo "==> building hermes/coder"
# docker build -t hermes/coder:latest "${DIR}/coder"

echo "==> done"
docker images | grep '^hermes/' || true
