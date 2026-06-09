# 画面一覧

Hermes の画面（Inertia + React ページ）一覧。`★` は Hermes 独自画面、それ以外は
Laravel React スターターキット由来（認証・設定の標準画面）。

すべて `/` 以外は `auth` ミドルウェアでログイン必須。

## Hermes 独自画面 ★

| 画面 | ルート | 説明 / 主な操作 | ページ |
|---|---|---|---|
| **Chat** ★ | `GET /chat`, `GET /chat/{conversation}` | 会話一覧＋メッセージ＋そのバッチのタスク一覧を表示。依頼を送信すると判断役が分解。5秒ポーリングでメッセージ/タスクを更新。タスクの PR リンクも表示 | [chat/index.tsx](../resources/js/pages/chat/index.tsx) |
| **Watch** ★ | `GET /watch` | 直近タスクの状態（待機/実行/完了/失敗）・retry・ブランチ・PR・**ログ末尾をライブ表示**（5秒ポーリング） | [watch/index.tsx](../resources/js/pages/watch/index.tsx) |
| **Repositories** ★ | `GET /repositories` | 対象リポジトリの **登録 / 一覧 / 削除**（name・git_url・default_branch・description）。※インライン編集 UI は未実装（API の更新経路はあり） | [repositories/index.tsx](../resources/js/pages/repositories/index.tsx) |

### 関連する非 GET ルート（画面からの操作）
- `POST /chat` 新規会話作成 / `POST /chat/{conversation}/messages` メッセージ送信（判断役ジョブ投入）
- `POST /repositories` 登録 / `PUT /repositories/{id}` 更新（UI 未接続）/ `DELETE /repositories/{id}` 削除

## スターターキット標準画面

| 画面 | ルート | 説明 | ページ |
|---|---|---|---|
| Welcome | `GET /`（公開） | ランディング | [welcome.tsx](../resources/js/pages/welcome.tsx) |
| Dashboard | `GET /dashboard` | 既定のプレースホルダ（Hermes では未使用に近い） | [dashboard.tsx](../resources/js/pages/dashboard.tsx) |
| Profile 設定 | `GET /settings/profile` | プロフィール編集 | [settings/profile.tsx](../resources/js/pages/settings/profile.tsx) |
| Security 設定 | `GET /settings/security` | パスワード/2FA/パスキー | [settings/security.tsx](../resources/js/pages/settings/security.tsx) |
| Appearance 設定 | `GET /settings/appearance` | ライト/ダーク等の外観 | [settings/appearance.tsx](../resources/js/pages/settings/appearance.tsx) |
| 認証系 | `login` / `register` / `forgot-password` / `reset-password` / `two-factor-challenge` / `verify-email` / `confirm-password` | ログイン・登録・パスワード再設定・2FA 等 | [auth/](../resources/js/pages/auth/) |

## ナビゲーション
サイドバー（[app-sidebar.tsx](../resources/js/components/app-sidebar.tsx)）に
**Dashboard / Chat / Watch / Repositories** の導線を配置。設定・ログアウトは右上のユーザーメニュー。

## 今後の画面候補（未実装）
- リポジトリの**編集フォーム**（現状は登録・削除のみ）
- タスク詳細ページ（ログ全文・差分・PR 状態）
- 判断役の**承認フロー**画面（分解結果を確認してから実行）
