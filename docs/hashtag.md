> この文書は、実装前に書いた設計の記録です。今の動きはコードと `CLAUDE.md` を参照してください。

# ハッシュタグ機能 設計書

GitHub Issue #10「ポストにハッシュタグ機能を追加する」の設計。実装コードはこの文書では扱わない。

## 概要

ポストに、あらかじめ用意されたタグを付けられるようにする。ポストに表示されたタグを押すと、そのタグが付いたポストだけを見られる。固定の選択肢から1つ選ぶトピック（`categories`）とは別に、1つのポストに複数のタグを付けられる。

### 仕様

- 用意するタグは `Laravel`、`テスト`、`日常`、`失敗談`、`勉強会` の5つ。画面では `#Laravel` のように `#` を付け、この順（`tags.id` の昇順）に表示する
- 作成（タイムライン上部の投稿フォーム）と編集画面で、チェックボックスから0〜5個を選ぶ。1つも選ばなくてよい
- 対象はポストのみ。本文・タイトル・リプライに書いた `#` はただの文字
- タグを付け替えられるのは投稿者本人のみ
- タグはタイムライン、ポスト詳細、絞り込んだ画面に表示する
- ポストに表示されたタグを押すと、そのタグのポストだけを新しい順に並べた画面（`/tags/{番号}`）を開く。見出しはタグ名と「← ホーム」で、投稿フォームは出さない
- タグだけを変えて更新しても「編集済み」を出す。何も変えずに更新したときは出さない
- 練習用データ：タグ5つの登録は `TagSeeder`、ポストへのタグ付けは `DatabaseSeeder`

### 今回やらないこと

- タグの追加・変更・削除の画面
- 複数タグでの絞り込み
- タグごとの件数の表示
- リプライへのタグ付け

### 設計で決めたこと

| 論点 | 決定 | 理由 |
| :--- | :--- | :--- |
| ポストとタグのつなぎ方 | 中間テーブル `post_tag`（多対多） | 1つのポストに複数のタグ、1つのタグに複数のポストが付くため |
| タグの URL | `/tags/{tag}`（`tags.id` の番号） | 今の `/posts/{post}` と同じ番号の形。日本語名が URL に入らず、存在しない番号は標準の404になる |
| 絞り込み画面の作り | 新しいビューを作らず、`posts.index` を使い回す | `index` のアイコン配色などのインラインの定義を、ビューをもう1枚作って複製しないため |
| 一覧の取得 | `Post::scopeTimeline()` に、取得条件（関連・いいねの数と押した状態・並び順）をまとめる | タイムラインと絞り込み画面で N+1 対策や並び順が食い違わないようにするため。`index` の結果は今と同じにする |
| 絞り込みの検索 | `whereHas('tags')` を使い、`belongsToMany` 経由の結合は使わない | 結合すると `latest()` の `created_at` が曖昧になる恐れがあるため |
| タグの付け替え | `posts.store` と `posts.update` の中だけで行う | 認可を今の `PostPolicy` に集める。タグだけを変えるルートは作らない |
| 「編集済み」 | タグの紐づけが変わったときだけ `$post->touch()` する | 紐づけの変更だけでは `posts.updated_at` が動かないため |
| テーブル名・マイグレーションの名前 | 既存の形（`2024_01_01_00000N_…`）に合わせる | `categories`（0）〜`likes`（3）の続きとして 4・5 にする |

## 受け入れ条件

Issue #10 の37項目と、この設計書の対応。確認の列のクラスは「テスト観点」の節を参照。

| # | 受け入れ条件（要点） | 設計の該当箇所 | 確認 |
| :--- | :--- | :--- | :--- |
| 1 | 作成・編集で用意されたタグを選んで保存できる | 画面（チェックボックス）、コントローラー `store`・`update` の `sync` | PostTagStoreTest、PostTagUpdateTest |
| 2 | タイムラインの各ポストにタグが出る（なければ何も出ない） | 画面（タグの行）、`with('tags')` | PostTagDisplayTest |
| 3 | タグを選ぶとそのタグのポストだけが並ぶ | ルート `tags.show`、`TagController::show` | TagFilterTest |
| 4 | 他人の編集画面の URL は403で、タグは変えられない | 既存の `edit` の `authorize` | PostTagUpdateTest |
| 5 | タグを選ばずに保存するとタグなしになる | `tag_ids` は任意、`sync([])` | PostTagStoreTest |
| 6 | 5つ全部を選ぶと、決まった順で表示される | `tags()` の並びは `tags.id` の昇順 | PostTagStoreTest、PostTagDisplayTest |
| 7 | 編集画面で今のタグにチェックが入る | 画面（`edit` の初期値） | PostTagUpdateTest |
| 8 | 編集でチェックを足し引きすると、そのとおりに変わる | `sync` | PostTagUpdateTest |
| 9 | 用意されていないタグは保存されず、メッセージが出る | `tag_ids.*` の `exists`、メッセージ | PostTagStoreTest、PostTagUpdateTest |
| 10 | 別の項目のエラーで戻ると、チェックは残り、保存済みのタグは変わらない | `old()` の扱い（注意点2） | PostTagStoreTest、PostTagUpdateTest |
| 11 | ポスト詳細にタグが出る | `show` の `load('tags')`、画面 | PostTagDisplayTest |
| 12 | 絞り込み画面に、新しい順のポスト、タグ名、「← ホーム」が出て、投稿フォームは出ない | `posts.index` の使い回し、画面 | TagFilterTest |
| 13 | 絞り込み画面で、編集・削除は本人だけ、返信といいねは全ポストに出る | 既存の `@can` と同じ記述 | TagFilterTest |
| 14 | 絞り込み画面でいいねを押すと、同じ画面にとどまる | `LikeController` の `back()`（変更なし） | TagFilterTest |
| 15 | ポストのないタグでは、メッセージが出る | 画面（0件の文言の切り替え） | TagFilterTest |
| 16 | 他人のポストへの更新は403で、タグは変わらない | 既存の `update` の `authorize` | PostTagUpdateTest |
| 17 | 未ログインでは、ログイン画面に移りデータは変わらない | `tags.show` を `auth` グループに置く | TagFilterTest、PostTagStoreTest、PostTagUpdateTest |
| 18 | タグ付きのポストを削除でき、絞り込み画面からも消える | `post_tag` の外部キーのカスケード削除 | PostTagDisplayTest、TagFilterTest |
| 19 | 追加前のポストはタグなしで、「編集済み」は付かない | マイグレーションはテーブル追加だけ。既存のポストは更新しない | PostTagDisplayTest、手動（`migrate` 後の確認） |
| 20 | 絞り込まないタイムラインは、全ポストが新しい順 | `scopeTimeline` の並びは今と同じ | PostTagDisplayTest |
| 21 | タイムラインの編集・削除は本人だけ | 既存の `@can`（変更なし） | PostTagDisplayTest |
| 22 | 絞り込み画面から更新・削除すると、タイムラインに戻る | リダイレクト先は今のまま（`posts.index`） | TagFilterTest |
| 23 | 他人のポストの削除は403で、ポストもタグも残る | 既存の `destroy` の `authorize` | PostTagDisplayTest |
| 24 | ポストの削除で、リプライといいねも消え、他のポストのタグは残る | カスケード削除 | PostTagDisplayTest |
| 25 | 空のタイトル・本文、存在しないトピックは今までどおりエラー | `validatePost` の既存ルールは変えない | PostTagStoreTest |
| 26 | タグ5つ＋本文140字は保存でき、141字は今のメッセージで落ちる | 同上 | PostTagStoreTest、PostTagUpdateTest |
| 27 | 改行を含む140字は、改行を1字と数えて保存できる | 検証前の CRLF → LF（変更なし） | PostTagStoreTest、PostTagUpdateTest |
| 28 | 何も変えずに更新すると、「編集済み」は出ない | 紐づけが変わらなければ `touch()` しない | PostTagUpdateTest |
| 29 | タグだけ変えて更新すると、「編集済み」が出る | 紐づけが変わったら `touch()` する | PostTagUpdateTest |
| 30 | 絞り込み画面でも、編集済みのポストに「編集済み」が出る | `posts.index` の使い回し | TagFilterTest |
| 31 | タグ付きのポストで、リプライの送信・削除が今までどおり動く | `ReplyController` は変更しない | PostTagDisplayTest |
| 32 | タグ付きのポストで、いいねが今までどおり動く | `LikeController` は変更しない | PostTagDisplayTest |
| 33 | タグを変えても、いいねの数・押した状態・リプライは残る | `sync` が触るのは `post_tag` だけ | PostTagUpdateTest |
| 34 | 絞り込み画面の押した状態は、見ている人のもの | `scopeTimeline` の `withExists` | TagFilterTest |
| 35 | 既存のテストが、書き換えなしで全部通る | 既存のテストは変更しない | `./vendor/bin/sail test` |
| 36 | `migrate:fresh --seed` で、タグ5つとタグ付きのポスト9件ができる | `TagSeeder`、`DatabaseSeeder` | TagSeederTest、手動 |
| 37 | `TagSeeder` を2回実行しても、タグは5つのまま | `firstOrCreate` | TagSeederTest |

## 変えないもの

- タイムラインの動き（一覧・編集・削除）、並び順（`created_at` の降順、同時刻は `id` の降順）
- 編集・削除の認可（`PostPolicy` は変更しない）。`AuthServiceProvider::$policies` も空のまま
- ポストの本文・タイトル・トピックの入力チェックとメッセージ（タグの項目を足すだけ）
- リプライ（`ReplyController`・`ReplyPolicy`・`replies`）
- いいね（`LikeController`・`likes`）。今の「元の画面に戻る」動き
- 作成・更新・削除のあとの移動先（`posts.index`）
- ログイン・登録（Fortify）まわり
- 既存のマイグレーションとテスト

### 既存機能への影響と注意点

| 既存機能 | 手を入れる所 | 注意点 |
| :--- | :--- | :--- |
| タイムラインの一覧 | 取得条件を `Post::scopeTimeline()` に移し、`with('tags')` を足す | 結果（件数・並び・いいねの数と押した状態）は今と同じにする |
| ポスト作成・編集 | `validatePost` に `tag_ids` を足し、`store`・`update` で `sync` する | 本文・タイトル・トピックのルールは変えない |
| ポスト詳細 | `show` で `tags` を読み込み、表示する | 他の表示は変えない |
| 削除 | 変更しない | `post_tag` のカスケード削除で、紐づけも消える |
| 「編集済み」 | `update` に、紐づけが変わったときの `touch()` を足す | 注意点1 |
| リプライ・いいね | 変更しない | `back()` で絞り込み画面にとどまる |

#### 注意点

1. **「編集済み」の判定**：`sync()` の戻り値の `attached`・`detached` が空でないときだけ `touch()` する。ポストの作成直後と同じ秒に更新すると `updated_at` が `created_at` と等しく、「編集済み」にならない（今の制約）。テストは `travelTo` で時刻を進める
2. **チェックを全部外したときの `old()`**：チェックがないとフィールド自体が送られないため、`old('tag_ids')` だけでは「全部外した」と「入力エラーなしで開いた」を区別できない。編集画面は `session()->hasOldInput()` が真なら `old('tag_ids', [])`、偽なら今のタグ、とする
3. **`tag_ids` を `create`・`update` に渡さない**：`$validated` から取り出してから、ポストの項目だけを渡す。`posts` の `$fillable` は変えない
4. **絞り込み画面のスクリプト**：`index` の文字数カウンターは `#content` を参照する。投稿フォームを隠すときは、スクリプトも一緒に外す
5. **0件の文言**：`index` の「まだポストがありません。」は、絞り込み画面では「このタグのポストはありません。」に切り替える
6. **テスト**：投稿フォームのチェックボックスにもタグ名が出る。ポストの中のタグを確かめるときは、ポスト1件分の `<article>` に切り分ける（`LikeTest` と同じ方法）
7. **シーダー**：`DatabaseSeeder` は `db:seed` でガードを外して動くため、タグ付けに `fillable` は要らない。`TagSeeder` はポストより先に呼ぶ。`migrate` だけではタグが入らないため、手順は `CLAUDE.md` に書く
8. **`#11`（下書き）・`#12`（検索）との重なり**：どちらも `PostController`、`index`・`edit` のビューを触る。絞り込みの取得に、下書きを除く条件（`#11`）を足す。タグの絞り込み画面には検索欄を出さない（`#12`）。後から入れる方が合わせる

## 増えるテーブル

### tags（タグ）

| カラム名 | データ型 | 制約 | 説明 |
| :--- | :--- | :--- | :--- |
| id | BIGINT | PRIMARY KEY, AUTO_INCREMENT | タグを1つずつ区別する番号。表示順にも使う |
| name | VARCHAR(255) | NOT NULL, UNIQUE | タグの名前（`#` は付けずに保存する） |
| created_at | TIMESTAMP | - | 登録した日時 |
| updated_at | TIMESTAMP | - | 更新した日時 |

- `name` を一意にして、`TagSeeder` を2回実行しても増えないようにする

### post_tag（ポストとタグの紐づけ）

| カラム名 | データ型 | 制約 | 説明 |
| :--- | :--- | :--- | :--- |
| post_id | BIGINT | NOT NULL, FOREIGN KEY（`posts.id`、削除時カスケード） | タグを付けたポスト |
| tag_id | BIGINT | NOT NULL, FOREIGN KEY（`tags.id`、削除時カスケード） | 付けたタグ |

- 主キーは (`post_id`, `tag_id`)。同じポストに同じタグが2回付かない
- 紐づけだけを持つ中間テーブルで、モデルは作らない。タイムスタンプも持たない
- ポストまたはユーザー（`posts.user_id`）が消えると、紐づけも消える

### マイグレーション

- `2024_01_01_000004_create_tags_table.php`
- `2024_01_01_000005_create_post_tag_table.php`
- `posts` ほか既存のテーブルは変更しない。今の DB に `migrate` を実行しても、既存のポストはタグなしのまま

### ER 図

```mermaid
erDiagram
    users ||--o{ posts : "投稿する"
    categories ||--o{ posts : "分類する"
    posts ||--o{ post_tag : "付けられる"
    tags ||--o{ post_tag : "付く"

    posts {
        bigint id PK
        bigint user_id FK
        bigint category_id FK
        string title
        text content
        timestamp created_at
        timestamp updated_at
    }
    tags {
        bigint id PK
        string name UK
        timestamp created_at
        timestamp updated_at
    }
    post_tag {
        bigint post_id PK, FK
        bigint tag_id PK, FK
    }
```

今回増えるのは `tags` と `post_tag` だけ。図に出していない `users`・`categories`・`replies`・`likes` は変更しない。

## 増える画面

### ルート

すべて既存と同じく `auth` ミドルウェアのグループ内。未ログインはログイン画面へリダイレクトされる。

| 画面・操作 | メソッド・パス | 名前 | 認可 | 成功時 |
| :--- | :--- | :--- | :--- | :--- |
| タグで絞り込んだ画面 | `GET /tags/{tag}` | `tags.show` | ログイン済みなら誰でも | 該当ポストを表示（0件でもメッセージ付きで表示） |
| ポスト作成（既存） | `POST /posts` | `posts.store` | ログイン済みなら誰でも | `tag_ids[]` も受け取り、タイムラインへ |
| ポスト更新（既存） | `PUT /posts/{post}` | `posts.update` | 投稿者本人のみ（`PostPolicy::update`）、他人は403 | `tag_ids[]` も受け取り、タイムラインへ |

- 存在しないタグの番号は、標準の404
- タグだけを変える専用のルートは作らない

### 画面の変更

| 画面 | 変更内容 |
| :--- | :--- |
| タイムライン（`posts.index`） | 投稿フォームに「タグ」のチェックボックス5つ（`name="tag_ids[]"`）。各ポストの本文の下に、`#名前` のリンク（`tags.show`）を表示（なければ行ごと出さない） |
| ポスト詳細（`posts.show`） | 対象ポストの本文の下に、タグを表示 |
| 編集画面（`posts.edit`） | 「タグ」のチェックボックス5つ。今のタグにチェックが入る（注意点2） |
| タグで絞り込んだ画面 | `posts.index` を使い回す。見出しの行は `#名前` と「← ホーム」（`posts.show` の「← ホーム」と同じ書き方）。投稿フォームとそのスクリプトは出さない。0件は「このタグのポストはありません。」 |

- チェックボックスのエラー（`tag_ids.*`）は、チェックボックスの下に表示する
- スタイルは、今のビューにならい各ビューのインライン `<style>`（`.tags`・`.tag`・`.tag-option`）に書く

## 入力チェックとメッセージ一覧

### タグ（`tag_ids`）

| 項目 | ルール | 備考 |
| :--- | :--- | :--- |
| tag_ids | 任意、配列 | 送られなければタグなし |
| tag_ids.* | 整数、`tags.id` に存在する | 用意されていないタグを弾く |

- バリデーションはコントローラー内の `$request->validate()`（今の `validatePost`、作成と更新で共通）。FormRequest は使わない
- エラー時は元の画面に戻り、ポストもタグも変わらない。チェックの状態は残す
- 同じ番号が重ねて送られても、`sync` がまとめるのでエラーにしない

### メッセージ

| 場面 | 種別 | メッセージ・結果 |
| :--- | :--- | :--- |
| 用意されていないタグが送られた（`tag_ids` が配列でない・空の要素・同じタグの重複を含む） | 入力エラー | 選んだタグが正しくありません。 |
| タグが6つ以上送られた | 入力エラー | タグは5つまで選べます。 |
| 本文が未入力 | 入力エラー | 本文を入力してください。（既存） |
| 本文が141文字以上 | 入力エラー | 本文は140文字以内で入力してください。（既存） |
| 他人のポストを更新・削除しようとした | 認可エラー | 403（Laravel 標準の画面） |
| 未ログインでアクセスした | 認証エラー | ログイン画面へリダイレクト |
| 存在しないタグの番号を指定した | 該当なし | 404（Laravel 標準の画面） |
| ポストのないタグを開いた | 空表示 | このタグのポストはありません。 |

### 認可

| 操作 | 誰ができるか | 実現のしかた |
| :--- | :--- | :--- |
| タグの付け替え（作成・更新） | 作成はログイン済み全員、付け替えは投稿者本人のみ | `posts.update` の `$this->authorize('update', $post)`（既存） |
| タグで絞り込んだ画面を見る | ログイン済みなら誰でも | `auth` ミドルウェア |

## テスト観点

`tests/Feature/` に新規5ファイルを追加する。いずれも `PostStoreTest` の形（`private User $user`・`private Category $category` を `setUp()` で作る。タグは `Tag::create` で作り、シーダーには頼らない）に合わせ、`use RefreshDatabase;`、日本語の `test_…`、`route()` の名前を使う。長いクラスは `// ---- 表示 ----` で区切る。

### PostTagStoreTest

- タグを選んで投稿すると、ポストにそのタグが付く（`assertDatabaseHas('post_tag', …)`）
- タグを選ばずに投稿すると、タグなしのポストになる
- 5つ全部を選ぶと、5つ付く
- 用意されていないタグの番号を送ると、「選んだタグが正しくありません。」で落ち、ポストは増えない（`assertDatabaseCount`）
- `tag_ids` が配列でないときも、同じメッセージで落ちる
- 本文が空・トピックが存在しないときは、タグを選んでいても今までどおり落ち、タグも付かない
- 本文140字は通り、141字は落ちる（タグ5つ選択）。CRLF の改行を含む140字は通る
- 別の項目の入力エラーで戻ると、選んだチェックが残る
- 未ログインでは、ログイン画面に移り、ポストもタグも増えない

### PostTagUpdateTest

- 編集画面を開くと、今のタグにチェックが入っている
- チェックを足したり外したりして更新すると、そのとおりに変わる
- チェックを全部外して更新すると、タグなしになる
- 用意されていないタグの番号を送ると落ち、タグは変わらない
- 入力エラーで戻ると、全部外した状態も含めて、チェックが残る
- **認可**：他人は編集画面が403、更新も403でタグは変わらない。未ログインはログイン画面に移りタグは変わらない
- **「編集済み」**：何も変えずに更新すると出ない。タグだけを変えると出る。`travelTo(now()->startOfSecond())` で時刻を固定し、作成より後の時刻に更新する
- タグを変えても、いいねの数・押した状態・リプライは残る
- 本文140字・141字・CRLF の境界（タグ5つ選択）

### TagFilterTest

- 絞り込んだ画面には、そのタグのポストだけが新しい順に並ぶ（`assertSeeInOrder`。同時刻でも `id` の降順で決まる）
- 見出しにタグ名と「← ホーム」が出て、投稿フォームは出ない
- 編集・削除は本人のポストにだけ出て、返信といいねは全ポストに出る（本人と他人の両方で確かめる）
- ポストのないタグでは「このタグのポストはありません。」が出る
- 存在しない番号は404（URL そのものを確かめる）
- いいねを押す・取り消すと、絞り込み画面にとどまり、数が変わる。押した状態は、見ている人のもの
- 編集済みのポストには「編集済み」が出る
- 絞り込み画面から更新・削除すると、タイムラインに戻る
- 未ログインでは、ログイン画面に移る

### PostTagDisplayTest

- タイムラインのポストに、そのポストのタグが決まった順で出る。タグのないポストには出ない（ポスト1件分の `<article>` に切り分けて確かめる）
- ポスト詳細にタグが出る
- 絞り込まないタイムラインは、タグの有無にかかわらず全ポストが新しい順に並び、編集・削除は本人にだけ出る
- **既存の動き**：タグ付きのポストを削除すると、エラーにならず、紐づけも消える。他のポストのタグは残る
- タグ・リプライ・いいねの付いたポストを削除すると、リプライといいねも消える
- 他人のポストの削除は403で、ポストもタグも残る
- タグ付きのポストで、リプライの送信・削除と、いいねの付け外しが今までどおり動き、タグは変わらず「編集済み」も出ない
- ユーザーを削除すると、そのユーザーのポストの紐づけも消える
- タグを付けていない既存のポストに、「編集済み」は出ない

### TagSeederTest

- `TagSeeder` を実行すると、5つのタグが決まった順で登録される
- 2回実行しても、5つのまま（`assertDatabaseCount`）
- `DatabaseSeeder` を実行すると、Issue の表にある9件のポストにタグが付き、残りのポストはタグなしで、「編集済み」は出ない

ここだけは、シーダー自体を確かめるため `$this->seed()` を使う。

### ブラウザでの確認（`/uat`）

- 投稿フォームと編集画面のチェックボックスの見た目と操作
- タグを押して絞り込み、「← ホーム」で戻る流れ
- 絞り込み画面で、投稿フォームが出ず、画面にエラーが出ていないこと（スクリプトのエラーがないこと）
- `migrate:fresh --seed` のあとの表示（練習用ポスト9件）

## モデルとコントローラーの処理

### モデル

| モデル | 変更 |
| :--- | :--- |
| `Tag`（新規） | `$fillable = ['name']`。`posts()`（`belongsToMany(Post::class)`）。`HasFactory` は他のモデルにならって付ける |
| `Post` | `tags()`：`belongsToMany(Tag::class)->orderBy('tags.id')`。`scopeTimeline()`：`with(['user', 'category', 'tags'])`、`withCount('likes')`、`withExists([...liked_by_me])`、`latest()->latest('id')` をまとめる。`isEdited()` と `$fillable` は変更しない |
| `User`・`Category`・`Reply`・`Like` | 変更しない |

### コントローラー

| コントローラー・処理 | 変更 |
| :--- | :--- |
| `PostController::index` | `Post::timeline()->get()` に置き換える。`Tag::orderBy('id')->get()` を `$tags` として渡す。`$tag` は `null` |
| `PostController::store` | `validatePost` の結果から `tag_ids` を取り出し、ポストの作成と `sync` を `DB::transaction` で行う。移動先は今のまま |
| `PostController::show` | `load(['user', 'category', 'tags'])` |
| `PostController::edit` | `$tags` を渡し、`$post->load('tags')` |
| `PostController::update` | `authorize` のあと、ポストの更新と `sync` を `DB::transaction` で行う。紐づけが変わったら `touch()`（注意点1）。移動先は今のまま |
| `PostController::validatePost` | `tag_ids`・`tag_ids.*` のルールとメッセージを足す。CRLF の置き換えと本文・タイトル・トピックのルールは変えない |
| `PostController::destroy` | 変更しない |
| `TagController::show`（新規） | `Post::timeline()->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id))->get()` を、`posts.index` に `$posts`・`$tag` を渡して表示する |
| `ReplyController`・`LikeController` | 変更しない |

### シーダー

| ファイル | 内容 |
| :--- | :--- |
| `TagSeeder`（新規） | 5つのタグを、決まった順に `firstOrCreate(['name' => …])` で登録する |
| `DatabaseSeeder` | ポストの登録より先に `$this->call(TagSeeder::class)` を呼ぶ。Issue の表の9件に `$post->tags()->attach(...)` する（`attach` はポストの更新日時を動かさない） |

## 実装順序

各段階でテストを書き、`./vendor/bin/sail test` を全件回して、通ってから次へ進む。

1. **土台**：`tags`・`post_tag` のマイグレーション、`Tag` モデル、`Post::tags()`、`TagSeeder`（`TagSeederTest` の前半）
2. **作成と更新**：`validatePost` に `tag_ids` を足し、`store`・`update` で `sync`。投稿フォームと編集画面のチェックボックス、`old()` の扱い（`PostTagStoreTest`、`PostTagUpdateTest`）
3. **「編集済み」**：紐づけが変わったときの `touch()`（`PostTagUpdateTest` の「編集済み」）
4. **表示**：タイムラインとポスト詳細にタグを表示。`Post::scopeTimeline()` に取得条件をまとめる（`PostTagDisplayTest`）
5. **絞り込み**：`tags.show` ルート、`TagController`、`posts.index` の使い回し（`TagFilterTest`）
6. **練習用データ**：`DatabaseSeeder` からの呼び出しとタグ付け（`TagSeederTest` の残り）
7. **仕上げ**：`CLAUDE.md` の「アプリの前提」「アーキテクチャ」の更新、`./vendor/bin/sail pint`、全テスト、ブラウザでの確認（`/uat`）、PR（テスト結果と、37項目の突き合わせ）
