<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\Reply;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        // 並び順と「編集済み」を確かめるため、時刻を固定する
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->other = User::factory()->create(['name' => 'たかし']);
    }

    private function makePost(string $title, string $content = '元の本文', array $overrides = []): Post
    {
        return Post::create(array_merge([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'content' => $content,
        ], $overrides));
    }

    private function search(string $keyword, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->get(route('posts.index', ['q' => $keyword]));
    }

    // キーワードは見出しと検索欄にも出るので、一覧に何が出たかはポストのタイトルを抜き出して比べる
    private function titles(string $keyword, ?User $as = null): array
    {
        preg_match_all('#<p class="post-title">(.*?)</p>#s', $this->search($keyword, $as)->assertOk()->getContent(), $matches);

        return array_map(fn ($title) => html_entity_decode($title, ENT_QUOTES), $matches[1]);
    }

    private function articleOf(string $keyword, string $title, ?User $as = null): string
    {
        return collect(explode('<article', $this->search($keyword, $as)->getContent()))->slice(1)
            ->first(fn ($article) => str_contains($article, $title));
    }

    // ---- 一致 ----

    public function test_タイトルにだけ含まれる言葉で検索するとそのポストが出て含まないポストは出ない(): void
    {
        $this->makePost('りんごの話');
        $this->makePost('みかんの話');

        $this->assertSame(['りんごの話'], $this->titles('りんご'));
    }

    public function test_本文にだけ含まれる言葉で検索するとそのポストが出て含まないポストは出ない(): void
    {
        $this->makePost('一つ目', 'りんごを食べた');
        $this->makePost('二つ目', 'みかんを食べた');

        $this->assertSame(['一つ目'], $this->titles('りんご'));
    }

    public function test_一致するポストは新しい順に並び同じ時刻なら後から書いた方が上になる(): void
    {
        $this->makePost('りんご 古い');
        $this->travel(1)->minutes();
        $this->makePost('りんご 同時刻の先');
        $this->makePost('りんご 同時刻の後');

        $this->assertSame(['りんご 同時刻の後', 'りんご 同時刻の先', 'りんご 古い'], $this->titles('りんご'));
    }

    public function test_半角空白で区切った2語は両方を含むポストだけが出る(): void
    {
        $this->makePost('りんごとみかん');
        $this->makePost('りんごの話', 'みかんも少し');
        $this->makePost('りんごだけ');
        $this->makePost('みかんだけ');

        $this->assertSame(['りんごの話', 'りんごとみかん'], $this->titles('りんご みかん'));
    }

    public function test_全角空白で区切っても半角空白と同じ結果になる(): void
    {
        $this->makePost('りんごの話', 'みかんも少し');
        $this->makePost('りんごだけ');

        $this->assertSame(['りんごの話'], $this->titles('りんご　みかん'));
    }

    public function test_大文字小文字と全角半角の英字は区別しない(): void
    {
        $this->makePost('Laravel の話');
        $this->makePost('別の話');

        $this->assertSame(['Laravel の話'], $this->titles('laravel'));
        $this->assertSame(['Laravel の話'], $this->titles('Ｌａｒａｖｅｌ'));
    }

    public function test_全角カナと半角カナは区別しない(): void
    {
        $this->makePost('ﾃﾞｰﾀの話');
        $this->makePost('テーブルの話');

        $this->assertSame(['ﾃﾞｰﾀの話'], $this->titles('データ'));
        $this->assertSame(['テーブルの話'], $this->titles('ﾃｰﾌﾞﾙ'));
    }

    public function test_全角の記号と対応する半角の記号は区別しない(): void
    {
        $pairs = ['￥' => '¥', '￠' => '¢', '￡' => '£', '￢' => '¬', '￤' => '¦', '￣' => '¯', '｟' => '⦅', '｠' => '⦆'];

        foreach ($pairs as $full => $half) {
            $this->makePost("全角の{$full}");
            $this->makePost("半角の{$half}");

            $this->assertSame(["半角の{$half}", "全角の{$full}"], $this->titles($full));
            $this->assertSame(["半角の{$half}", "全角の{$full}"], $this->titles($half));
        }
    }

    public function test_結合文字の濁点を含むポストは合成済みの言葉で検索できる(): void
    {
        // 見た目では区別できないので、結合文字はコードポイントで書く
        $decomposed = "か\u{3099}っこう";
        $this->makePost($decomposed);

        $this->assertSame([$decomposed], $this->titles('がっこう'));
        // 合成した結果は「が」なので、濁点のない「か」には一致しない
        $this->assertSame([], $this->titles('か'));
    }

    public function test_結合文字の濁点を含むキーワードは合成済みのポストに一致する(): void
    {
        $this->makePost('がっこう');
        $this->makePost('かっこう');

        $this->assertSame(['がっこう'], $this->titles("か\u{3099}っこう"));
    }

    public function test_結合文字の半濁点も合成して比べる(): void
    {
        $decomposed = "は\u{309A}ん";
        $this->makePost($decomposed);

        $this->assertSame([$decomposed], $this->titles('ぱん'));
    }

    public function test_半角カナに結合文字の濁点が付いていても一致する(): void
    {
        $decomposed = "ｶ\u{3099}ラス";
        $this->makePost($decomposed);

        $this->assertSame([$decomposed], $this->titles('ガラス'));
    }

    public function test_不正な文字コードを含むポストを比べても落ちない(): void
    {
        $post = new Post(['title' => "\xFF", 'content' => '本文']);

        $this->assertFalse($post->matchesKeywords(['りんご']));
    }

    public function test_ひらがなで検索するとカタカナだけのポストは出ない(): void
    {
        $this->makePost('ネコの話');
        $this->makePost('ねこの話');

        $this->assertSame(['ねこの話'], $this->titles('ねこ'));
    }

    public function test_濁点の有無は区別する(): void
    {
        $this->makePost('はばの話');
        $this->makePost('ははの話');

        $this->assertSame(['ははの話'], $this->titles('はは'));
    }

    public function test_パーセントはそのままの文字として扱う(): void
    {
        $this->makePost('100%の話');
        $this->makePost('100点の話');

        $this->assertSame(['100%の話'], $this->titles('%'));
    }

    public function test_アンダースコアはそのままの文字として扱う(): void
    {
        $this->makePost('snake_case の話');
        $this->makePost('camelCase の話');

        $this->assertSame(['snake_case の話'], $this->titles('_'));
    }

    public function test_キーワードが0でも検索される(): void
    {
        $this->makePost('0件の話');
        $this->makePost('別の話');

        $this->assertSame(['0件の話'], $this->titles('0'));
    }

    // ---- 対象外 ----

    public function test_リプライにだけ含まれる言葉では出ない(): void
    {
        $post = $this->makePost('ポスト');
        Reply::create(['post_id' => $post->id, 'user_id' => $this->other->id, 'content' => 'りんご']);

        $this->assertSame([], $this->titles('りんご'));
    }

    public function test_トピック名と投稿者名にだけ含まれる言葉では出ない(): void
    {
        $this->makePost('ポスト');

        $this->assertSame([], $this->titles('雑記'));
        $this->assertSame([], $this->titles('はるか'));
    }

    public function test_タグ名にだけ一致する言葉では出ない(): void
    {
        $post = $this->makePost('ポスト');
        $post->tags()->attach(Tag::create(['name' => '勉強会']));

        $this->assertSame([], $this->titles('勉強会'));
    }

    public function test_下書きは本人にも他人にも出ない(): void
    {
        $this->makePost('りんごの下書き', 'りんご', ['status' => Post::STATUS_DRAFT]);

        $this->assertSame([], $this->titles('りんご'));
        $this->assertSame([], $this->titles('りんご', $this->other));
    }

    // ---- 空欄と長さ ----

    public function test_空欄や空白だけの検索はエラーにならず投稿フォームのあるタイムラインが出る(): void
    {
        $this->makePost('古いポスト');
        $this->travel(1)->minutes();
        $this->makePost('新しいポスト');

        foreach (['', '   ', '　　'] as $keyword) {
            $this->assertSame(['新しいポスト', '古いポスト'], $this->titles($keyword));
            $this->search($keyword)
                ->assertSee('<form class="composer"', false)
                ->assertDontSee('の検索結果')
                ->assertDontSee('<p class="error">', false);
        }
    }

    public function test_100字のキーワードは検索される(): void
    {
        $keyword = str_repeat('あ', 100);
        $this->makePost('一致するポスト', $keyword);
        $this->makePost('別のポスト');

        $this->assertSame(['一致するポスト'], $this->titles($keyword));
        $this->search($keyword)->assertDontSee('キーワードは100文字以内で入力してください。');
    }

    public function test_101字のキーワードはメッセージを出していつものタイムラインを表示し入力を残す(): void
    {
        // 間の空白も字数に含める
        $keyword = str_repeat('あ', 50).' '.str_repeat('い', 50);
        $this->makePost('ポスト');

        $this->assertSame(['ポスト'], $this->titles($keyword));
        $this->search($keyword)
            ->assertSee('<p class="error">キーワードは100文字以内で入力してください。</p>', false)
            ->assertSee('value="'.$keyword.'"', false)
            ->assertSee('<form class="composer"', false)
            ->assertDontSee('の検索結果');
    }

    public function test_キーワードが配列で届いてもタイムラインが出る(): void
    {
        $this->makePost('ポスト');

        $this->actingAs($this->user)
            ->get(route('posts.index', ['q' => ['a']]))
            ->assertOk()
            ->assertSee('<p class="post-title">ポスト</p>', false)
            ->assertSee('<form class="composer"', false);
    }

    // ---- 画面 ----

    public function test_検索せずに開くと検索欄と投稿フォームがあり全ポストが新しい順に並ぶ(): void
    {
        $this->makePost('古いポスト');
        $this->travel(1)->minutes();
        $this->makePost('新しいポスト');

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('<form class="search" action="'.route('posts.index').'" method="GET" role="search">', false)
            ->assertSee('<form class="composer"', false)
            ->assertSeeInOrder(['新しいポスト', '古いポスト']);
    }

    public function test_検索結果には見出しとホームへのリンクとキーワードが出て投稿フォームは出ない(): void
    {
        $this->makePost('りんごの話');

        $this->search('りんご')
            ->assertSee('<a href="'.route('posts.index').'">← ホーム</a>', false)
            ->assertSee('「りんご」の検索結果')
            ->assertSee('name="q" value="りんご"', false)
            ->assertDontSee('<form class="composer"', false)
            ->assertDontSee('content-counter', false);
    }

    public function test_結果の画面から別の言葉を検索すると結果が変わる(): void
    {
        $this->makePost('りんごの話');
        $this->makePost('みかんの話');

        $this->search('りんご')
            ->assertSee('<form class="search" action="'.route('posts.index').'" method="GET" role="search">', false);
        $this->assertSame(['みかんの話'], $this->titles('みかん'));
    }

    public function test_一致するポストがないとメッセージが出る(): void
    {
        $this->makePost('ポスト');

        $this->search('りんご')
            ->assertOk()
            ->assertSee('一致するポストはありません。')
            ->assertDontSee('まだポストがありません。');
    }

    public function test_scriptを含むキーワードは文字として表示される(): void
    {
        $keyword = '<script>alert(1)</script>';

        $this->search($keyword)
            ->assertDontSee($keyword, false)
            ->assertSee('「'.e($keyword).'」の検索結果', false)
            ->assertSee('value="'.e($keyword).'"', false);
    }

    public function test_タグの絞り込み画面には検索欄が出ない(): void
    {
        $tag = Tag::create(['name' => 'Laravel']);

        $this->actingAs($this->user)
            ->get(route('tags.show', $tag))
            ->assertOk()
            ->assertDontSee('<form class="search"', false)
            ->assertDontSee('name="q"', false);
    }

    // ---- 結果での操作 ----

    public function test_編集と削除は本人のポストにだけ出て返信といいねは全ポストに出る(): void
    {
        $mine = $this->makePost('はるかのりんご');
        $theirs = $this->makePost('たかしのりんご', '元の本文', ['user_id' => $this->other->id]);

        foreach ([[$this->user, $mine, $theirs], [$this->other, $theirs, $mine]] as [$viewer, $own, $others]) {
            $ownArticle = $this->articleOf('りんご', $own->title, $viewer);
            $othersArticle = $this->articleOf('りんご', $others->title, $viewer);

            $this->assertStringContainsString(route('posts.edit', $own), $ownArticle);
            // posts.destroy は返信リンクと同じ URL なので、削除フォームの action で確かめる
            $this->assertStringContainsString('action="'.route('posts.destroy', $own).'"', $ownArticle);
            $this->assertStringNotContainsString(route('posts.edit', $others), $othersArticle);
            $this->assertStringNotContainsString('action="'.route('posts.destroy', $others).'"', $othersArticle);

            foreach ([[$own, $ownArticle], [$others, $othersArticle]] as [$post, $article]) {
                $this->assertStringContainsString('href="'.route('posts.show', $post).'">返信</a>', $article);
                $this->assertStringContainsString('action="'.route('likes.store', $post).'"', $article);
            }
        }
    }

    public function test_編集済みのポストには編集済みが出る(): void
    {
        $post = $this->makePost('りんごの話');

        $this->travel(1)->minutes();
        $post->touch();

        $this->assertStringContainsString('編集済み', $this->articleOf('りんご', 'りんごの話'));
    }

    public function test_いいねを押しても取り消しても同じ検索結果にとどまり数が変わる(): void
    {
        $post = $this->makePost('りんごの話');
        $results = route('posts.index', ['q' => 'りんご']);

        $this->actingAs($this->user)
            ->from($results)
            ->post(route('likes.store', $post))
            ->assertRedirect($results);
        $this->assertDatabaseCount('likes', 1);
        $this->assertMatchesRegularExpression('/class="count">1</', $this->articleOf('りんご', 'りんごの話'));

        $this->actingAs($this->user)
            ->from($results)
            ->delete(route('likes.destroy', $post))
            ->assertRedirect($results);
        $this->assertDatabaseCount('likes', 0);
        $this->assertMatchesRegularExpression('/class="count">0</', $this->articleOf('りんご', 'りんごの話'));
    }

    public function test_いいねの押した状態は見ている人のものになる(): void
    {
        $post = $this->makePost('りんごの話');
        Like::create(['post_id' => $post->id, 'user_id' => $this->user->id]);

        $this->assertStringContainsString('aria-pressed="true"', $this->articleOf('りんご', 'りんごの話'));
        $this->assertStringContainsString('aria-pressed="false"', $this->articleOf('りんご', 'りんごの話', $this->other));
    }

    public function test_編集画面のキャンセルはタイムラインに戻る(): void
    {
        $post = $this->makePost('りんごの話');

        $this->actingAs($this->user)
            ->from(route('posts.index', ['q' => 'りんご']))
            ->get(route('posts.edit', $post))
            ->assertSee('<a href="'.route('posts.index').'" class="btn btn-secondary">キャンセル</a>', false);
    }

    public function test_検索結果から開いた編集を更新するとタイムラインに戻る(): void
    {
        $post = $this->makePost('りんごの話');

        $this->actingAs($this->user)
            ->from(route('posts.edit', $post))
            ->put(route('posts.update', $post), [
                'title' => '編集後のタイトル',
                'category_id' => $this->category->id,
                'content' => '編集後の本文',
            ])
            ->assertRedirect(route('posts.index'));

        $this->assertSame('編集後のタイトル', $post->fresh()->title);
    }

    public function test_検索結果で削除するとタイムラインに戻る(): void
    {
        $post = $this->makePost('りんごの話');

        $this->actingAs($this->user)
            ->from(route('posts.index', ['q' => 'りんご']))
            ->delete(route('posts.destroy', $post))
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 0);
    }

    // ---- 認可 ----

    public function test_未ログインで検索のURLを開くとログイン画面に移る(): void
    {
        $this->get(route('posts.index', ['q' => 'りんご']))->assertRedirect(route('login'));
    }

    public function test_他人は検索結果のポストを編集も削除もできない(): void
    {
        $post = $this->makePost('りんごの話');

        $this->actingAs($this->other)->get(route('posts.edit', $post))->assertForbidden();
        $this->actingAs($this->other)->delete(route('posts.destroy', $post))->assertForbidden();

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'title' => 'りんごの話']);
    }

    // ---- 既存の動き ----

    public function test_検索してもデータは変わらず編集済みも付かない(): void
    {
        $post = $this->makePost('りんごの話');
        $before = $post->fresh()->getAttributes();

        $this->travel(1)->minutes();
        $this->search('りんご')->assertDontSee('編集済み');

        $this->assertDatabaseCount('posts', 1);
        $this->assertSame($before, $post->fresh()->getAttributes());
    }
}
