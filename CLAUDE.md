# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 概要

投稿を一覧・編集・削除できる小さな Laravel 10 アプリ（チュートリアル教材）。Tutorial 13〜15 でこのアプリ 1 本を題材に設計・実装・仕組み化を進める。Tutorial 13 は設計書づくり、Tutorial 14 以降でこのアプリに機能を足していく。

## コマンド

すべて Laravel Sail（Docker）経由で実行する。ホストの `php` / `composer` は前提にしない。

```bash
./vendor/bin/sail up -d                        # 起動（http://localhost）
./vendor/bin/sail artisan migrate --seed       # テーブル作成＋練習用データ
./vendor/bin/sail artisan migrate:fresh --seed # DB を作り直す
./vendor/bin/sail artisan test                 # 全テスト
./vendor/bin/sail artisan test --filter=テスト名 # 1 件だけ（クラス名・メソッド名で絞る）
./vendor/bin/sail artisan test tests/Feature/ExampleTest.php
./vendor/bin/sail pint                         # コード整形（Laravel Pint）
./vendor/bin/sail down                         # 停止
```

- テストは `phpunit.xml` で `DB_DATABASE=testing` を使う（Sail の MySQL コンテナ初回起動時に `testing` DB が自動作成される）。
- 初回の `migrate` で「Connection refused」が出たら MySQL の起動待ち。少し待って再実行する。
- 今の DB を残したままタグを足すときは、`migrate` のあとに `./vendor/bin/sail artisan db:seed --class=TagSeeder` を実行する（`migrate` だけではタグの選択肢が空になる）。
- 練習用アカウント（シーダー）: `usera@example.com` / `userb@example.com`、パスワードはどちらも `password`。各自 2 件ずつ投稿あり（user A が `/posts/1`・`/posts/2`、user B が `/posts/3`・`/posts/4`）。

## アーキテクチャ

- **認証は Laravel Fortify**。ログイン・登録・ログアウトのルートは Fortify が登録するので `routes/web.php` には無い。ビューの紐づけは `app/Providers/FortifyServiceProvider.php`（`auth.login` / `auth.register`）、登録処理は `app/Actions/Fortify/CreateNewUser.php`。ログイン後の遷移先は `config/fortify.php` の `home`（`/posts`）。
- **投稿機能**は `PostController`（index / store / show / edit / update / destroy）、**リプライ**は `ReplyController`（store / destroy）、**いいね**は `LikeController`（store / destroy）、**タグの絞り込み**は `TagController`（show）。ルートはすべて `auth` ミドルウェアのグループ内。
- **認可は `PostPolicy`**（`update` / `delete` とも「投稿者本人のみ」）。`AuthServiceProvider::$policies` は空で、Policy はモデル名からの自動検出に頼っている。コントローラ側で `$this->authorize()` を呼び、他人の投稿は 403。ビュー側でも編集・削除ボタンを本人にだけ出している。
- **データ**: `users` 1—* `posts` *—1 `categories`。`posts.user_id` はユーザー削除でカスケード削除、`category_id` は制約のみ。`likes`（`post_id` と `user_id` の組は一意）はポスト・ユーザーの削除でカスケード削除。`posts` *—* `tags` は中間テーブル `post_tag`（モデルなし）で、ポストの削除でカスケード削除。バリデーションはコントローラ内の `$request->validate()`（FormRequest は未使用）。
- **ビュー**は `resources/views/` の Blade。共通レイアウトは無く、各ビューが独立した HTML でスタイルをインライン `<style>` に持つ。Vite 用のアセットは実質使っていない。
- テストは `tests/Feature/` に `PostStoreTest` / `PostUpdateTest` / `ReplyTest` / `LikeTest` / `PostEditedMarkTest` / `PostTagStoreTest` / `PostTagUpdateTest` / `PostTagDisplayTest` / `TagFilterTest` / `TagSeederTest`（＋ひな形の ExampleTest）がある。

## アプリの前提

依頼文に毎回書かなくてよいよう、変更の前提としてここに置く。挙動を変えたときはこの節も更新する。

### タイムラインの今の動き（`/posts`）

- 今ある動き（一覧・編集・削除）を壊さない。
- 一度でも編集されたポストには「編集済み」が出る。列は足さず、`Post::isEdited()`（`updated_at` が `created_at` より後）で判定する。リプライといいねは `posts.updated_at` を触らないので、それだけでは出ない（`Like` に `$touches` を付けない）。
- 各ポストにいいねのボタンと数が出る。押すと `likes.store`（POST）で 1 つ増えて押した状態（`aria-pressed="true"`、`liked` クラス）になり、もう一度押すと `likes.destroy`（DELETE）で減る。押した状態は人ごとに別。数と押したかは `Post::scopeTimeline()` で `withCount` / `withExists` にまとめて取る。

### タグ

- タグは `Laravel`・`テスト`・`日常`・`失敗談`・`勉強会` の 5 つ（`TagSeeder`）。画面では `#` を付け、`tags.id` の昇順に出す。本文などに書いた `#` はただの文字。
- 投稿フォームと編集画面のチェックボックスで 0〜5 個を選ぶ。付け替えは `posts.store` / `posts.update` の中だけで行う。
- タグはタイムライン・ポスト詳細・絞り込み画面に出る。押すと `tags.show`（`/tags/{tag}`）で、そのタグのポストだけが新しい順に並ぶ。ビューは `posts.index` の使い回しで、投稿フォームは出ない。
- タグだけを変えて更新しても「編集済み」が出る（紐づけが変わったときだけ `touch()` する）。

### 編集画面（`/posts/{post}/edit`）

- 本文の文字数は 140 字まで（`max:140`）。新規投稿・リプライと同じ条件。

### メッセージの言語

- 入力チェックのメッセージは日本語。`validate()` の第 2 引数でフィールドごとに日本語を指定する（例: `'content.required' => '本文を入力してください。'`）。新しい入力項目を足したら、そのメッセージも日本語で書く。

## 作業の進め方

- 最後に結果を報告する。何件通ったか、直した箇所、回していないテストがあればその理由を書く。失敗が残るなら「通った」と言わずそのまま書く。

## PR の書き方

PR の本文に次の 2 つを必ず書く。

- **テスト結果**: 実行したコマンド（`./vendor/bin/sail test`）と結果（通過・失敗の件数）。
- **受け入れ条件の突き合わせ**: 依頼にあった受け入れ条件を 1 つずつ挙げ、それぞれを満たす根拠（対応するテスト名、または手で確認した内容）を対応づける。根拠のない条件は「未確認」と明記する。

## 設計書の書き方

機能を足すときの設計書は 1 枚ごとに、次の見出しをこの順で並べる。該当しない見出しも省かず、「なし」と書く。

1. 概要
2. 受け入れ条件
3. 変えないもの
4. 増えるテーブル
5. 増える画面
6. 入力チェックとメッセージ一覧
7. テスト観点

## リポジトリ内のフォルダの扱い

- `docs/` — 学習者が Tutorial 13 で作った設計書（章ごとに `docs/13-N/`）。Markdown と draw.io（`.drawio` と書き出した `.png`）。ファイル名の接頭辞が題材を表す: `post-` はこの投稿アプリ、`cafe-` はカフェのモバイルオーダー演習、`expense-` は経費精算アプリ演習、`register-` は会員登録のテスト設計。機能を足すときは `post-` の設計書（API・権限・ER・テスト観点など）が参考になる。
- `answers/` — Tutorial 13 の解答例。**アプリのコードとは無関係**で、機能追加の際に読む必要はない。編集もしない。
