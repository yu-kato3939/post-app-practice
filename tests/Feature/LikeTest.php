<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        // 作成と編集が同じ秒に収まると updated_at が動かないので、時刻を固定して進める
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->other = User::factory()->create(['name' => 'たかし']);
    }

    private function makePost(?User $owner = null, string $title = '元のタイトル'): Post
    {
        return Post::create([
            'user_id' => ($owner ?? $this->user)->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'content' => '元の本文',
        ]);
    }

    private function like(Post $post, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.index'))
            ->post(route('likes.store', $post));
    }

    private function unlike(Post $post, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.index'))
            ->delete(route('likes.destroy', $post));
    }

    /**
     * タイムラインのうち、そのタイトルのポスト 1 件分の HTML を返す。
     * 1 ポスト = 1 つの <article>。ポストごとに数と見た目を見分けるため、ポスト単位に切り分ける。
     */
    private function articleOf(User $viewer, string $title): string
    {
        $html = $this->actingAs($viewer)->get(route('posts.index'))->getContent();

        return collect(explode('<article', $html))->slice(1)
            ->first(fn ($article) => str_contains($article, $title));
    }

    /**
     * そのタイトルのポストの、いいねのフォーム（action が /posts/{id}/like のもの）だけを返す。
     * 本人のポストには削除フォームも出て、そちらにも _method=DELETE があるので、記事全体では見分けられない。
     */
    private function likeFormOf(User $viewer, string $title): string
    {
        preg_match('#<form action="[^"]*/posts/\d+/like".*?</form>#s', $this->articleOf($viewer, $title), $matches);

        return $matches[0] ?? '';
    }

    // ---- 表示 ----

    public function test_タイムラインのポストそれぞれにいいねのボタンと数が出る(): void
    {
        $first = $this->makePost(title: '一つ目');
        $this->makePost(title: '二つ目');
        Like::create(['post_id' => $first->id, 'user_id' => $this->other->id]);

        $this->assertStringContainsString('class="like-btn"', $this->articleOf($this->user, '一つ目'));
        $this->assertStringContainsString('class="like-btn"', $this->articleOf($this->user, '二つ目'));
        $this->assertMatchesRegularExpression('/class="count">1</', $this->articleOf($this->user, '一つ目'));
        $this->assertMatchesRegularExpression('/class="count">0</', $this->articleOf($this->user, '二つ目'));
    }

    public function test_押していないポストは押していない見た目で_押したポストは押した見た目になる(): void
    {
        $liked = $this->makePost(title: '押したポスト');
        $this->makePost(title: '押していないポスト');
        Like::create(['post_id' => $liked->id, 'user_id' => $this->user->id]);

        $likedArticle = $this->articleOf($this->user, '押したポスト');
        $this->assertStringContainsString('aria-pressed="true"', $likedArticle);
        $this->assertStringContainsString('like-btn liked', $likedArticle);

        $plainArticle = $this->articleOf($this->user, '押していないポスト');
        $this->assertStringContainsString('aria-pressed="false"', $plainArticle);
        $this->assertStringNotContainsString('liked', $plainArticle);
    }

    public function test_押したポストのボタンは取り消し用_押していないポストのボタンは付ける用の宛先になる(): void
    {
        $liked = $this->makePost(title: '押したポスト');
        $plain = $this->makePost(title: '押していないポスト');
        Like::create(['post_id' => $liked->id, 'user_id' => $this->user->id]);

        $likedForm = $this->likeFormOf($this->user, '押したポスト');
        $plainForm = $this->likeFormOf($this->user, '押していないポスト');

        // likes.store と likes.destroy は同じ URL なので、URL ではなく送り方（DELETE の _method）まで見る。
        // 記事全体で探すと、本人のポストに出る削除フォームの _method=DELETE に当たってしまうので、いいねのフォームだけを見る
        $this->assertStringContainsString('action="'.route('likes.destroy', $liked).'"', $likedForm);
        $this->assertStringContainsString('name="_method" value="DELETE"', $likedForm);
        $this->assertStringContainsString('action="'.route('likes.store', $plain).'"', $plainForm);
        $this->assertStringNotContainsString('name="_method"', $plainForm);
    }

    public function test_別のアカウントで見ると_そのアカウントが押していないポストは押していない見た目のまま数だけが増えている(): void
    {
        $post = $this->makePost(title: '人気のポスト');
        Like::create(['post_id' => $post->id, 'user_id' => $this->user->id]);

        $mine = $this->articleOf($this->user, '人気のポスト');
        $this->assertStringContainsString('aria-pressed="true"', $mine);
        $this->assertMatchesRegularExpression('/class="count">1</', $mine);

        // 別のアカウントでログインし直す。押したのは user だけなので、other には押した見た目が移らない
        $theirs = $this->articleOf($this->other, '人気のポスト');
        $this->assertStringContainsString('aria-pressed="false"', $theirs);
        $this->assertStringNotContainsString('liked', $theirs);
        $this->assertMatchesRegularExpression('/class="count">1</', $theirs);
    }

    // ---- 送信 ----

    public function test_押していないポストを押すと数が1つ増えて押した状態になる(): void
    {
        $post = $this->makePost(title: '押す対象');

        $this->like($post)->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $this->user->id]);

        $article = $this->articleOf($this->user, '押す対象');
        $this->assertMatchesRegularExpression('/class="count">1</', $article);
        $this->assertStringContainsString('aria-pressed="true"', $article);
    }

    public function test_押した状態でもう一度押すと数が1つ減って押していない状態に戻る(): void
    {
        $post = $this->makePost(title: '押す対象');
        $this->like($post);

        $this->unlike($post)->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('likes', 0);

        $article = $this->articleOf($this->user, '押す対象');
        $this->assertMatchesRegularExpression('/class="count">0</', $article);
        $this->assertStringContainsString('aria-pressed="false"', $article);
    }

    public function test_自分が押したあとに別の人が押すと数は2になり_それぞれの押した状態は別々になる(): void
    {
        $post = $this->makePost(title: '押す対象');

        $this->like($post);
        $this->like($post, $this->other);

        $this->assertDatabaseCount('likes', 2);

        // other が外しても user のいいねは残る
        $this->unlike($post, $this->other);

        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $this->user->id]);
        $this->assertDatabaseMissing('likes', ['post_id' => $post->id, 'user_id' => $this->other->id]);
    }

    public function test_他人のポストにもいいねできる(): void
    {
        $post = $this->makePost($this->other, '他人のポスト');

        $this->like($post)->assertRedirect(route('posts.index'));

        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $this->user->id]);
    }

    public function test_押した状態でもう一度付ける要求が来ても数は増えない(): void
    {
        $post = $this->makePost();
        $this->like($post);

        // 画面を開いたまま別タブで押された場合など、同じ要求が重なっても 1 人 1 いいねのまま
        $this->like($post)->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('likes', 1);
    }

    public function test_押していないポストを外す要求が来ても何も起きず_他人のいいねも消えない(): void
    {
        $post = $this->makePost();
        Like::create(['post_id' => $post->id, 'user_id' => $this->other->id]);

        $this->unlike($post)->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $this->other->id]);
    }

    public function test_存在しないポストにはいいねできない(): void
    {
        $this->actingAs($this->user)->post('/posts/9999/like')->assertNotFound();
        $this->actingAs($this->user)->delete('/posts/9999/like')->assertNotFound();

        $this->assertDatabaseCount('likes', 0);
    }

    // ---- 認可 ----
    // いいねはログインしていれば誰でも誰のポストにでも押せる（投稿者本人に絞らない）ので、他人 → 403 の組は無い

    public function test_未ログインではいいねできずログイン画面に飛ばされる(): void
    {
        $post = $this->makePost();

        $this->from(route('posts.index'))
            ->post(route('likes.store', $post))
            ->assertRedirect('/login');

        $this->assertDatabaseCount('likes', 0);
    }

    public function test_未ログインではいいねを外せずログイン画面に飛ばされる(): void
    {
        $post = $this->makePost();
        Like::create(['post_id' => $post->id, 'user_id' => $this->user->id]);

        $this->from(route('posts.index'))
            ->delete(route('likes.destroy', $post))
            ->assertRedirect('/login');

        $this->assertDatabaseCount('likes', 1);
    }

    // ---- 既存の動き ----

    public function test_いいねを付けても外しても編集済みは出ず_posts_の更新時刻も動かない(): void
    {
        $post = $this->makePost();
        $updatedAt = $post->updated_at;

        $this->travel(1)->minutes();
        $this->like($post);
        $this->unlike($post);
        $this->like($post, $this->other);

        $this->assertFalse($post->fresh()->isEdited());
        $this->assertTrue($post->fresh()->updated_at->eq($updatedAt));
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertDontSee('編集済み');
    }

    public function test_編集済みのポストにいいねしても編集済みは出たまま(): void
    {
        $post = $this->makePost();

        $this->travel(1)->minutes();
        $this->actingAs($this->user)->put(route('posts.update', $post), [
            'title' => '編集後のタイトル',
            'category_id' => $this->category->id,
            'content' => '編集後の本文',
        ]);

        $this->like($post, $this->other);

        $this->assertStringContainsString('編集済み', $this->articleOf($this->user, '編集後のタイトル'));
        $this->assertTrue($post->fresh()->isEdited());
    }

    public function test_いいねの付いたポストを削除すると一覧から消えいいねも消える(): void
    {
        $post = $this->makePost();
        $this->like($post);
        $this->like($post, $this->other);

        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->delete(route('posts.destroy', $post))
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('likes', 0);
    }

    public function test_ユーザーを削除するとそのユーザーのいいねも消えて_ほかの人のいいねは残る(): void
    {
        $post = $this->makePost($this->other);
        $this->like($post);
        $this->like($post, $this->other);

        $this->user->delete();

        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $this->other->id]);
    }

    public function test_いいねが付いていても編集と削除は投稿者本人にだけ出るまま(): void
    {
        $post = $this->makePost();
        $this->like($post, $this->other);
        // posts.destroy は返信リンク（posts.show）と同じ URL なので、URL だけでなく削除フォームの action で確かめる
        $destroyForm = 'action="'.route('posts.destroy', $post).'"';

        $this->actingAs($this->user)->get(route('posts.index'))
            ->assertSee(route('posts.edit', $post), false)
            ->assertSee($destroyForm, false);

        $this->actingAs($this->other)->get(route('posts.index'))
            ->assertDontSee(route('posts.edit', $post), false)
            ->assertDontSee($destroyForm, false);
    }

    public function test_他人のポストは編集も削除もできないまま(): void
    {
        $post = $this->makePost();
        $this->like($post, $this->other);

        $this->actingAs($this->other)
            ->put(route('posts.update', $post), [
                'title' => '乗っ取り',
                'category_id' => $this->category->id,
                'content' => '乗っ取り',
            ])
            ->assertForbidden();
        $this->actingAs($this->other)->delete(route('posts.destroy', $post))->assertForbidden();

        $this->assertSame('元のタイトル', $post->fresh()->title);
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_いいねしてもリプライとポスト作成はそのまま動く(): void
    {
        $post = $this->makePost();
        $this->like($post);

        $this->actingAs($this->user)
            ->from(route('posts.show', $post))
            ->post(route('replies.store', $post), ['content' => 'リプライ本文'])
            ->assertRedirect(route('posts.show', $post));
        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), [
                'title' => '新しいタイトル',
                'category_id' => $this->category->id,
                'content' => '新しい本文',
            ])
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('replies', 1);
        $this->assertDatabaseCount('posts', 2);
        $this->assertDatabaseCount('likes', 1);
    }
}
