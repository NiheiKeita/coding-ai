# Hermes

チャットで開発依頼を送ると、Hermes が依頼を解釈してリポジトリごとのタスクに分解し、
使い捨て Docker コンテナで Claude Code を動かしてコード修正・テスト・PR 作成まで自動化する
オーケストレーションシステム。

> **現在の実装状況: Phase 1〜3（MVP 一通り・実機確認済み）**
> チャット → 判断役による依頼分解 → 準備/実装コンテナでローカル修正・commit
> → **GitHub へ push → PR 作成** → **ウォッチページでライブ表示**、までが動作する。
> タスク実行（コンテナ起動）は `HERMES_EXECUTE_TASKS=true` で有効化する。
> push/PR は `HERMES_GITHUB_TOKEN` 設定時のみ実行（未設定ならローカル commit で完了）。

---

## アーキテクチャ概要

| コンポーネント | 役割 | トークン |
|---|---|---|
| **Worker**（Laravel 本体） | チャット受付・参照リポジトリ同期・clone --local/ブランチ作成・コンテナ起動・状態管理・commit 検証・push・GitHub API で PR 作成 | GitHub/composer/npm を保持 |
| **判断役 / Planner**（使い捨てコンテナ） | 依頼をタスク配列(JSON)に分解 | GitHub等なし（Anthropic API へは通信） |
| **準備 / Prepare**（使い捨てコンテナ） | composer/npm install | あり（install 用） |
| **実装役 / Coder**（使い捨てコンテナ） | コード修正・test/lint・commit・pr.md 書き出し | GitHub等なし（Anthropic API へは通信） |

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

# 7. Docker イメージをビルド（base → planner → prepare → coder）
./docker/build.sh

# 8. ~/.claude にサブスクログイン済みであることを確認
#   未ログインなら、ホスト側で `claude` を一度起動してログインしておく
ls ~/.claude
```

> **判断役コンテナの認証について（macOS / WSL 両対応・実機確認済み）**
> 判断役/実装役コンテナは非 root ユーザー（`node`）で `claude` を実行する
> （`--dangerously-skip-permissions` は root では使えないため）。
> Claude サブスク認証は Worker が **プラットフォーム差を吸収して** コンテナへ渡す
> （[ClaudeCredentials.php](app/Services/Claude/ClaudeCredentials.php)）。GitHub 等のトークンは渡さない。
> - **WSL / Linux**: `~/.claude/.credentials.json` をファイルから読む。
> - **macOS**: 認証トークンは Keychain に保存されるため
>   `security find-generic-password -s "Claude Code-credentials"` で取り出す。
>   初回は `php`/キューワーカーに対しキーチェーンアクセスの許可ダイアログが出ることがある
>   → 「常に許可」を選ぶ。サービス名が異なる場合は `HERMES_CLAUDE_KEYCHAIN_SERVICE` で変更可能。
>
> どちらの OS でも、取り出した認証は実行のたびに使い捨ての入力ディレクトリ（`:ro`）経由で
> コンテナへ渡り、コンテナ内 `$HOME/.claude` に展開される。実行後に破棄される。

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
**Watch** で各タスクの状態とログをライブ表示（5秒ポーリング）、PR 作成後は PR リンクも表示される。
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

手動確認の例（分解のみ・Phase 1）: Chat で
「app-server と frontend の型を Swagger に合わせて直して、admin-web に CSV 出力も追加して」
と送ると、3 リポジトリ向けの 3 タスクに分解され、タスク一覧に表示される。

実行まで通す: `.env` に `HERMES_EXECUTE_TASKS=true` を設定し、`./docker/build.sh`
でイメージを用意のうえ `php artisan queue:work` を起動する。タスクごとに
参照リポジトリ同期 → `clone --local`＋ブランチ作成 → 準備コンテナ(install) →
実装コンテナ(claude が修正・test・commit・`pr.md`) → Worker が新規 commit を検証 →
（`HERMES_GITHUB_TOKEN` 設定時）GitHub へ push → PR 作成、まで自動で進む。
作業フォルダは `storage/app/work/{taskId}` に残る。進捗は **Watch** ページで確認できる。

push/PR を実際に行うには `HERMES_GITHUB_TOKEN`（repo 権限の PAT）を設定し、対象リポジトリの
`git_url` を GitHub（`git@github.com:owner/repo.git` 等）にすること。main へのマージ防止は
GitHub のブランチ保護に委ねる。タイムアウトしたコンテナは強制停止し、失敗タスクは
エラーログをプロンプトに追記して最大 `HERMES_MAX_RETRIES` 回まで自動リトライする。

---

## 設定（`config/hermes.php` / `.env`）

| 変数 | 既定 | 説明 |
|---|---|---|
| `HERMES_EXECUTE_TASKS` | `false` | true で実行パイプライン（準備→実装→commit 検証）を有効化 |
| `HERMES_MAX_CONCURRENT_TASKS` | `2` | 同時実行コンテナ数の上限（サブスクのレート制限保護） |
| `HERMES_PLANNER_HISTORY_LIMIT` | `10` | 判断役に渡す直近会話履歴の件数 |
| `HERMES_DEFAULT_REPOSITORY` | （未設定） | 分解失敗時のフォールバック先リポジトリ名 |
| `HERMES_CLAUDE_HOME` | `$HOME/.claude` | サブスク認証の在りか（Linux はこの配下の `.credentials.json`） |
| `HERMES_CLAUDE_KEYCHAIN_SERVICE` | `Claude Code-credentials` | macOS の Keychain サービス名 |
| `HERMES_AI_NETWORK` | （未設定=default bridge） | AI コンテナの `--network`。将来 Anthropic API のみ許可するネットワークに絞る用 |
| `HERMES_REPOS_PATH` | `storage/app/repos` | 参照リポジトリ本体の置き場（`/repos/{name}`） |
| `HERMES_WORK_PATH` | `storage/app/work` | タスクごとの作業フォルダ |
| `HERMES_GIT_USER_NAME` / `_EMAIL` | `Hermes Bot` / … | commit 作者 |
| `HERMES_BRANCH_PREFIX` | `feature/hermes-` | 作業ブランチ名の接頭辞 |
| `HERMES_GITHUB_TOKEN` / `HERMES_COMPOSER_AUTH` / `HERMES_NPM_TOKEN` | （未設定） | 準備コンテナにのみ渡す install 用トークン（AI コンテナには渡さない） |
| `HERMES_MAX_RETRIES` | `2` | 失敗タスクの自動リトライ上限（エラーログをプロンプトに追記して再試行） |
| `HERMES_DOCKER_BINARY` | `docker` | docker 実行バイナリ |

---

## ディレクトリ構成（主要）

```
app/Enums/             TaskStatus, MessageRole, LogStream
app/Models/            Conversation, Message, Repository, Task, TaskLog
app/Services/Docker/   DockerRunner, DockerRunSpec, Mount, ContainerResult
app/Services/Planner/  PlannerService, PlannerPromptBuilder, PlannedTask
app/Services/Claude/   ClaudeCredentials（mac=Keychain / Linux=ファイル）
app/Services/Git/      ReferenceRepoManager（/repos の sync）
app/Services/GitHub/   GitHubService（push・PR 作成・git_url パース）
app/Services/Workspace/ WorkspaceManager（clone --local・branch・commit 検証）
app/Services/Task/     ContainerSpecFactory, CoderPromptBuilder
app/Jobs/              RunPlannerJob, ProcessTaskJob, Middleware/LimitTaskConcurrency
app/Http/Controllers/  ChatController, WatchController, RepositoryController
app/Support/           TaskStateMachine
resources/js/pages/    chat/index.tsx, watch/index.tsx, repositories/index.tsx
docker/                base/, planner/, prepare/, coder/, build.sh
docs/                  implementation-plan.md（計画書）
```

---

## ロードマップ

- **Phase 1（実装済み）**: チャット・判断役による分解・タスク生成・UI 表示
- **Phase 2（実装済み）**: 参照リポジトリ同期・clone --local/ブランチ作成・準備コンテナ(install)・実装コンテナ(claude で修正/test/commit/pr.md)・commit 検証・同時実行上限・自動リトライ
- **Phase 3（実装済み）**: Worker による push・GitHub API での PR 作成・ウォッチページ（ライブ表示）・コンテナタイムアウト処理
- **今後**: PR レビュー対応（追いコミット）・判断役の承認フロー/学習メモリ・SSE/WebSocket 化・Slack/Teams 通知・AI コンテナのネットワーク絞り込み・GitHub App 化 ほか（[docs/implementation-plan.md](docs/implementation-plan.md) 参照）

> 本番想定は WSL。開発は macOS でも可（Docker/PHP/Node が動けば同様に動作する）。
> 詳細な設計は [docs/implementation-plan.md](docs/implementation-plan.md)、画面一覧は [docs/screens.md](docs/screens.md) を参照。
