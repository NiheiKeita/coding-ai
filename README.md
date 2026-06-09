# Hermes

チャットで開発依頼を送ると、Hermes が依頼を解釈してリポジトリごとのタスクに分解し、
使い捨て Docker コンテナで Claude Code を動かしてコード修正・テスト・PR 作成まで自動化する
オーケストレーションシステム。

> **現在の実装状況: Phase 1（縦割り MVP の第1スライス）**
> チャット → 判断役による依頼分解 → タスク生成 → UI 表示 までが動作する。
> 準備/実装コンテナ・push・PR 作成・ウォッチページは Phase 2 / 3 で実装する（未実装）。

---

## アーキテクチャ概要

| コンポーネント | 役割 | トークン |
|---|---|---|
| **Worker**（Laravel 本体） | チャット受付・コンテナ起動・状態管理・push/PR（Phase 3） | GitHub/composer/npm を保持 |
| **判断役 / Planner**（使い捨てコンテナ） | 依頼をタスク配列(JSON)に分解 | なし（`--network none`） |
| **準備 / Prepare**（使い捨てコンテナ・Phase 2） | clone・ブランチ作成・install | あり |
| **実装役 / Coder**（使い捨てコンテナ・Phase 2） | コード修正・test/lint・commit | なし（`--network none`） |

**セキュリティ原則**: 会社資産にアクセスできるトークンは AI コンテナに渡さない。
Claude サブスク認証（`~/.claude`）だけは `:ro`（読み取り専用）でマウントする。

技術スタック: Laravel 13 / Inertia + React 19 (TypeScript) / SQLite / database queue / Docker。

---

## 必要なもの

- PHP 8.4+ / Composer 2
- Node.js 20+ / npm
- Docker（判断役コンテナの実行に使用）
- Claude Code CLI にサブスク（Pro/Max）でログイン済みであること（`~/.claude` が存在する）

---

## セットアップ（clone 後にやること）

```bash
# 1. リポジトリを clone
git clone <this-repo> hermes && cd hermes

# 2. PHP 依存をインストール
composer install

# 3. JS 依存をインストール
npm install

# 4. 環境ファイルを用意してアプリキーを生成
cp .env.example .env
php artisan key:generate

# 5. SQLite データベースファイルを作成
touch database/database.sqlite

# 6. マイグレーション＋初期リポジトリ投入（テストユーザーも作成される）
php artisan migrate --seed
#   → ログイン用: test@example.com（パスワードは UserFactory のデフォルト "password"）

# 7. 判断役の Docker イメージをビルド（base → planner）
./docker/build.sh

# 8. ~/.claude にサブスクログイン済みであることを確認
#   未ログインなら、ホスト側で `claude` を一度起動してログインしておく
ls ~/.claude
```

### 起動（開発時は 3 つのプロセスを並行起動）

```bash
# ターミナル A: Vite（フロントエンド）
npm run dev

# ターミナル B: Web サーバー
php artisan serve

# ターミナル C: キューワーカー（判断役ジョブを処理する。これが無いと分解されない）
php artisan queue:work
```

ブラウザで http://localhost:8000 を開き、`test@example.com` でログイン。
左メニューの **Chat** から依頼を送ると、判断役がタスクに分解する。
**Repositories** で対象リポジトリ（name / git_url / description）を登録・編集できる。
`description` は判断役がどのリポジトリへ振り分けるかの判断に使われるため、丁寧に書くこと。

---

## 動作確認

```bash
# 自動テスト（Docker 不要。Process::fake で判断役コンテナを差し替える）
php artisan test --filter=PlannerTest

# フロントエンドの型チェック
npm run types:check
```

手動確認の例: Chat で
「app-server と frontend の型を Swagger に合わせて直して、admin-web に CSV 出力も追加して」
と送ると、3 リポジトリ向けの 3 タスクに分解され、タスク一覧に表示される。

---

## 設定（`config/hermes.php` / `.env`）

| 変数 | 既定 | 説明 |
|---|---|---|
| `HERMES_EXECUTE_TASKS` | `false` | Phase 1 は false。true で実行パイプライン有効化（Phase 2） |
| `HERMES_MAX_CONCURRENT_TASKS` | `2` | 同時実行コンテナ数の上限（サブスクのレート制限保護） |
| `HERMES_PLANNER_HISTORY_LIMIT` | `10` | 判断役に渡す直近会話履歴の件数 |
| `HERMES_DEFAULT_REPOSITORY` | （未設定） | 分解失敗時のフォールバック先リポジトリ名 |
| `HERMES_CLAUDE_HOME` | `$HOME/.claude` | コンテナに `:ro` マウントするサブスク認証ディレクトリ |
| `HERMES_DOCKER_BINARY` | `docker` | docker 実行バイナリ |

---

## ディレクトリ構成（主要）

```
app/Enums/            TaskStatus, MessageRole, LogStream
app/Models/           Conversation, Message, Repository, Task, TaskLog
app/Services/Docker/  DockerRunner, DockerRunSpec, Mount, ContainerResult
app/Services/Planner/ PlannerService, PlannerPromptBuilder, PlannedTask
app/Jobs/             RunPlannerJob, ProcessTaskJob（Phase 1 では実行スキップ）
app/Http/Controllers/ ChatController, RepositoryController
app/Support/          TaskStateMachine
resources/js/pages/   chat/index.tsx, repositories/index.tsx
docker/               base/, planner/（+ prepare/, coder/ は Phase 2 stub）, build.sh
```

---

## ロードマップ

- **Phase 1（実装済み）**: チャット・判断役による分解・タスク生成・UI 表示
- **Phase 2**: 準備/実装コンテナ・参照リポジトリ方式の clone・ローカル git・テスト実行
- **Phase 3**: Worker による push・GitHub API での PR 作成・ウォッチページ・リトライ/タイムアウト

> 本番想定は WSL。開発は macOS でも可（Docker/PHP/Node が動けば同様に動作する）。
