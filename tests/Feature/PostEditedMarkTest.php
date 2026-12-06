<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Reply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostEditedMarkTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        // 作成と編集が同じ秒に収まると updated_at が動かないので、時刻を固定して進める
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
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

    private function update(Post $post, array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.edit', $post))
            ->put(route('posts.update', $post), array_merge([
                'title' => '編集後のタイトル',
                'category_id' => $this->category->id,
                'content' => '編集後の本文',
            ], $overrides));
    }

    // ---- 表示 ----

    public function test_一度も編集していないポストには編集済みが出ない(): void
    {
        $this->makePost();

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertOk()
            ->assertDontSee('編集済み');
    }

    public function test_自分のポストを編集して保存するとタイムラインのそのポストに編集済みが出る(): void
    {
        $post = $this->makePost();

        $this->travel(1)->minutes();
        $this->update($post)->assertRedirect(route('posts.index'));

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('編集後のタイトル')
            ->assertSee('編集済み');

        $this->assertTrue($post->fresh()->isEdited());
    }

    public function test_編集済みが出るのは編集したポストだけで他のポストには出ない(): void
    {
        $edited = $this->makePost(title: '編集するポスト');
        $this->makePost(title: '触らないポスト');

        $this->travel(1)->minutes();
        $this->update($edited, ['title' => '編集したポスト']);

        $html = $this->actingAs($this->user)->get(route('posts.index'))->getContent();

        // 1 ポスト = 1 つの <article>。ポスト単位に切り分けて、どちらに出ているかを見る
        $articles = collect(explode('<article', $html))->slice(1);
        $editedArticle = $articles->first(fn ($a) => str_contains($a, '編集したポスト'));
        $untouchedArticle = $articles->first(fn ($a) => str_contains($a, '触らないポスト'));

        $this->assertStringContainsString('編集済み', $editedArticle);
        $this->assertStringNotContainsString('編集済み', $untouchedArticle);
    }

    public function test_他人のポストが編集されていてもタイムラインに編集済みが出る(): void
    {
        $other = User::factory()->create(['name' => 'たかし']);
        $post = $this->makePost($other);

        $this->travel(1)->minutes();
        $this->update($post, as: $other);

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('編集済み');
    }

    // ---- 編集されない操作では出ない ----

    public function test_入力チェックで弾かれた編集では編集済みにならない(): void
    {
        $post = $this->makePost();

        $this->travel(1)->minutes();
        $this->update($post, ['content' => str_repeat('あ', 141)])
            ->assertSessionHasErrors('content');

        $this->assertFalse($post->fresh()->isEdited());
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertDontSee('編集済み');
    }

    public function test_他人のポストは編集できず編集済みにもならない(): void
    {
        $post = $this->makePost();
        $other = User::factory()->create();

        $this->travel(1)->minutes();
        $this->update($post, as: $other)->assertForbidden();

        $this->assertFalse($post->fresh()->isEdited());
        $this->assertSame('元のタイトル', $post->fresh()->title);
    }

    public function test_未ログインでは編集できず編集済みにもならない(): void
    {
        $post = $this->makePost();

        $this->travel(1)->minutes();
        $this->from(route('posts.edit', $post))
            ->put(route('posts.update', $post), [
                'title' => '編集後のタイトル',
                'category_id' => $this->category->id,
                'content' => '編集後の本文',
            ])
            ->assertRedirect('/login');

        $this->assertFalse($post->fresh()->isEdited());
    }

    // ---- 既存の動きが変わっていないこと ----

    public function test_リプライが付いただけでは編集済みにならない(): void
    {
        $post = $this->makePost();

        $this->travel(1)->minutes();
        $this->actingAs($this->user)
            ->post(route('replies.store', $post), ['content' => 'リプライ本文']);

        $this->assertSame(1, Reply::count());
        $this->assertFalse($post->fresh()->isEdited());
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertDontSee('編集済み');
    }

    public function test_編集済みのポストでも編集と削除は本人にだけ出るまま(): void
    {
        $post = $this->makePost();
        $this->travel(1)->minutes();
        $this->update($post);
        $other = User::factory()->create();
        // posts.destroy は返信リンク（posts.show）と同じ URL なので、URL だけでなく削除フォームの action で確かめる
        $destroyForm = 'action="'.route('posts.destroy', $post).'"';

        $this->actingAs($this->user)->get(route('posts.index'))
            ->assertSee(route('posts.edit', $post), false)
            ->assertSee($destroyForm, false);

        $this->actingAs($other)->get(route('posts.index'))
            ->assertSee('編集済み')
            ->assertDontSee(route('posts.edit', $post), false)
            ->assertDontSee($destroyForm, false);
    }

    public function test_編集済みのポストを削除すると一覧から消える(): void
    {
        $post = $this->makePost();
        $this->travel(1)->minutes();
        $this->update($post);

        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->delete(route('posts.destroy', $post))
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 0);
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertDontSee('編集済み');
    }
}
