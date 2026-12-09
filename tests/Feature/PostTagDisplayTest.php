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

class PostTagDisplayTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    private Tag $laravel;

    private Tag $testing;

    protected function setUp(): void
    {
        parent::setUp();

        // 並び順と「編集済み」を確かめるため、時刻を固定する
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->other = User::factory()->create(['name' => 'たかし']);
        $this->laravel = Tag::create(['name' => 'Laravel']);
        $this->testing = Tag::create(['name' => 'テスト']);
    }

    private function makePost(string $title, array $tags = [], ?User $owner = null): Post
    {
        $post = Post::create([
            'user_id' => ($owner ?? $this->user)->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'content' => '元の本文',
        ]);

        foreach ($tags as $tag) {
            $post->tags()->attach($tag);
        }

        return $post;
    }

    // 投稿フォームにもタグ名が出るので、ポスト 1 件分の <article> に切り分けて確かめる
    private function articleOf(string $title): string
    {
        $html = $this->actingAs($this->user)->get(route('posts.index'))->getContent();

        return collect(explode('<article', $html))->slice(1)
            ->first(fn ($article) => str_contains($article, $title));
    }

    private function destroy(Post $post, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.index'))
            ->delete(route('posts.destroy', $post));
    }

    // ---- 表示 ----

    public function test_タイムラインのポストにタグが決まった順で出る(): void
    {
        // 付けた順に左右されないことを見るため、逆順で付ける
        $this->makePost('タグ付き', [$this->testing, $this->laravel]);

        $article = $this->articleOf('タグ付き');

        $this->assertStringContainsString('href="'.route('tags.show', $this->laravel).'" class="tag">#Laravel</a>', $article);
        $this->assertStringContainsString('href="'.route('tags.show', $this->testing).'" class="tag">#テスト</a>', $article);
        $this->assertLessThan(strpos($article, '#テスト'), strpos($article, '#Laravel'));
    }

    public function test_タグのないポストにはタグの行が出ない(): void
    {
        $this->makePost('タグ付き', [$this->laravel]);
        $this->makePost('タグなし');

        $this->assertStringNotContainsString('class="tags"', $this->articleOf('タグなし'));
    }

    public function test_ポスト詳細にタグが出る(): void
    {
        $post = $this->makePost('タグ付き', [$this->laravel]);

        $this->actingAs($this->user)
            ->get(route('posts.show', $post))
            ->assertSee('href="'.route('tags.show', $this->laravel).'" class="tag">#Laravel</a>', false)
            ->assertDontSee('#テスト');
    }

    public function test_タイムラインはタグの有無にかかわらず全ポストが新しい順に並ぶ(): void
    {
        $this->makePost('一つ目', [$this->laravel]);
        $this->travel(1)->minutes();
        $this->makePost('二つ目');
        $this->makePost('三つ目', [$this->testing]);

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSeeInOrder(['三つ目', '二つ目', '一つ目']);
    }

    public function test_タグ付きのポストの編集と削除は本人にだけ出る(): void
    {
        $post = $this->makePost('タグ付き', [$this->laravel]);
        // posts.destroy は返信リンクと同じ URL なので、削除フォームの action で確かめる
        $destroyForm = 'action="'.route('posts.destroy', $post).'"';

        $this->actingAs($this->user)->get(route('posts.index'))
            ->assertSee(route('posts.edit', $post), false)
            ->assertSee($destroyForm, false);

        $this->actingAs($this->other)->get(route('posts.index'))
            ->assertDontSee(route('posts.edit', $post), false)
            ->assertDontSee($destroyForm, false);
    }

    public function test_タグを付けていないポストに編集済みは出ない(): void
    {
        $this->makePost('タグなし');

        $this->assertStringNotContainsString('編集済み', $this->articleOf('タグなし'));
    }

    // ---- 削除・認可 ----

    public function test_タグ付きのポストを削除すると紐づけも消え他のポストのタグは残る(): void
    {
        $post = $this->makePost('消すポスト', [$this->laravel]);
        $kept = $this->makePost('残すポスト', [$this->testing]);

        $this->destroy($post)->assertRedirect(route('posts.index'));

        $this->assertDatabaseMissing('post_tag', ['post_id' => $post->id]);
        $this->assertDatabaseHas('post_tag', ['post_id' => $kept->id, 'tag_id' => $this->testing->id]);
    }

    public function test_タグとリプライといいねの付いたポストを削除するとリプライといいねも消える(): void
    {
        $post = $this->makePost('消すポスト', [$this->laravel]);
        Reply::create(['post_id' => $post->id, 'user_id' => $this->other->id, 'content' => 'リプライ本文']);
        Like::create(['post_id' => $post->id, 'user_id' => $this->other->id]);

        $this->destroy($post);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('replies', 0);
        $this->assertDatabaseCount('likes', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_他人のポストは削除できずポストもタグも残る(): void
    {
        $post = $this->makePost('タグ付き', [$this->laravel]);

        $this->destroy($post, $this->other)->assertForbidden();

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('post_tag', 1);
    }

    public function test_未ログインでは削除できずポストもタグも残る(): void
    {
        $post = $this->makePost('タグ付き', [$this->laravel]);

        $this->delete(route('posts.destroy', $post))->assertRedirect(route('login'));

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('post_tag', 1);
    }

    public function test_ユーザーを削除するとそのユーザーのポストの紐づけも消える(): void
    {
        $this->makePost('はるかのポスト', [$this->laravel]);
        $kept = $this->makePost('たかしのポスト', [$this->laravel], $this->other);

        $this->user->delete();

        $this->assertDatabaseCount('post_tag', 1);
        $this->assertDatabaseHas('post_tag', ['post_id' => $kept->id]);
    }

    // ---- 既存の動き ----

    public function test_タグ付きのポストでリプライを送って消してもタグは変わらず編集済みも出ない(): void
    {
        $post = $this->makePost('タグ付き', [$this->laravel]);
        $this->travel(1)->minutes();

        $this->actingAs($this->user)
            ->post(route('replies.store', $post), ['content' => 'リプライ本文'])
            ->assertRedirect(route('posts.show', $post));
        $this->assertDatabaseCount('replies', 1);

        $this->actingAs($this->user)
            ->delete(route('replies.destroy', Reply::firstOrFail()))
            ->assertRedirect(route('posts.show', $post));

        $this->assertDatabaseCount('replies', 0);
        $this->assertDatabaseCount('post_tag', 1);
        $this->assertFalse($post->fresh()->isEdited());
    }

    public function test_タグ付きのポストでいいねを付け外ししてもタグは変わらず編集済みも出ない(): void
    {
        $post = $this->makePost('タグ付き', [$this->laravel]);
        $this->travel(1)->minutes();

        $this->actingAs($this->user)->post(route('likes.store', $post));
        $this->assertDatabaseCount('likes', 1);

        $this->actingAs($this->user)->delete(route('likes.destroy', $post));

        $this->assertDatabaseCount('likes', 0);
        $this->assertDatabaseCount('post_tag', 1);
        $this->assertFalse($post->fresh()->isEdited());
    }
}
