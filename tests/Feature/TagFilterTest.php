<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    private Tag $laravel;

    private Tag $daily;

    protected function setUp(): void
    {
        parent::setUp();

        // 並び順と「編集済み」を確かめるため、時刻を固定する
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->other = User::factory()->create(['name' => 'たかし']);
        $this->laravel = Tag::create(['name' => 'Laravel']);
        $this->daily = Tag::create(['name' => '日常']);
    }

    private function makePost(string $title, ?Tag $tag = null, ?User $owner = null): Post
    {
        $post = Post::create([
            'user_id' => ($owner ?? $this->user)->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'content' => '元の本文',
        ]);

        if ($tag) {
            $post->tags()->attach($tag);
        }

        return $post;
    }

    private function filtered(?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->get(route('tags.show', $this->laravel));
    }

    private function articleOf(User $viewer, string $title): string
    {
        return collect(explode('<article', $this->filtered($viewer)->getContent()))->slice(1)
            ->first(fn ($article) => str_contains($article, $title));
    }

    // ---- 表示 ----

    public function test_そのタグのポストだけが新しい順に並ぶ(): void
    {
        $this->makePost('古いポスト', $this->laravel);
        $this->travel(1)->minutes();
        $this->makePost('新しいポスト', $this->laravel);
        $this->makePost('別のタグのポスト', $this->daily);
        $this->makePost('タグのないポスト');

        $this->filtered()
            ->assertOk()
            ->assertSeeInOrder(['新しいポスト', '古いポスト'])
            ->assertDontSee('別のタグのポスト')
            ->assertDontSee('タグのないポスト');
    }

    public function test_同じ時刻なら後から書いたポストが先に出る(): void
    {
        $this->makePost('一つ目', $this->laravel);
        $this->makePost('二つ目', $this->laravel);

        $this->filtered()->assertSeeInOrder(['二つ目', '一つ目']);
    }

    public function test_見出しにタグ名とホームへのリンクが出て投稿フォームは出ない(): void
    {
        $this->makePost('ポスト', $this->laravel);

        $this->filtered()
            ->assertSee('<span>#Laravel</span>', false)
            ->assertSee('<a href="'.route('posts.index').'">← ホーム</a>', false)
            ->assertDontSee('<form class="composer"', false)
            ->assertDontSee('content-counter', false);
    }

    public function test_編集と削除は本人のポストにだけ出て返信といいねは全ポストに出る(): void
    {
        $mine = $this->makePost('はるかのポスト', $this->laravel);
        $theirs = $this->makePost('たかしのポスト', $this->laravel, $this->other);

        foreach ([[$this->user, $mine, $theirs], [$this->other, $theirs, $mine]] as [$viewer, $own, $others]) {
            $ownArticle = $this->articleOf($viewer, $own->title);
            $othersArticle = $this->articleOf($viewer, $others->title);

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

    public function test_ポストのないタグではメッセージが出る(): void
    {
        $this->makePost('別のタグのポスト', $this->daily);

        $this->filtered()
            ->assertOk()
            ->assertSee('このタグのポストはありません。')
            ->assertDontSee('まだポストがありません。');
    }

    public function test_存在しないタグは404になる(): void
    {
        $this->actingAs($this->user)->get('/tags/9999')->assertNotFound();
    }

    public function test_編集済みのポストには編集済みが出る(): void
    {
        $post = $this->makePost('編集するポスト', $this->laravel);

        $this->travel(1)->minutes();
        $post->touch();

        $this->assertStringContainsString('編集済み', $this->articleOf($this->user, '編集するポスト'));
    }

    // ---- いいね ----

    public function test_いいねを押しても取り消しても絞り込み画面にとどまり数が変わる(): void
    {
        $post = $this->makePost('押すポスト', $this->laravel);

        $this->actingAs($this->user)
            ->from(route('tags.show', $this->laravel))
            ->post(route('likes.store', $post))
            ->assertRedirect(route('tags.show', $this->laravel));
        $this->assertMatchesRegularExpression('/class="count">1</', $this->articleOf($this->user, '押すポスト'));

        $this->actingAs($this->user)
            ->from(route('tags.show', $this->laravel))
            ->delete(route('likes.destroy', $post))
            ->assertRedirect(route('tags.show', $this->laravel));
        $this->assertMatchesRegularExpression('/class="count">0</', $this->articleOf($this->user, '押すポスト'));
    }

    public function test_いいねの押した状態は見ている人のものになる(): void
    {
        $post = $this->makePost('人気のポスト', $this->laravel);
        Like::create(['post_id' => $post->id, 'user_id' => $this->user->id]);

        $this->assertStringContainsString('aria-pressed="true"', $this->articleOf($this->user, '人気のポスト'));
        $this->assertStringContainsString('aria-pressed="false"', $this->articleOf($this->other, '人気のポスト'));
    }

    // ---- 更新・削除 ----

    public function test_更新するとタイムラインに戻る(): void
    {
        $post = $this->makePost('ポスト', $this->laravel);

        $this->actingAs($this->user)
            ->from(route('posts.edit', $post))
            ->put(route('posts.update', $post), [
                'title' => '編集後のタイトル',
                'category_id' => $this->category->id,
                'content' => '編集後の本文',
                'tag_ids' => [$this->laravel->id],
            ])
            ->assertRedirect(route('posts.index'));

        $this->assertSame('編集後のタイトル', $post->fresh()->title);
    }

    public function test_削除するとタイムラインに戻り絞り込み画面からも消える(): void
    {
        $post = $this->makePost('消すポスト', $this->laravel);

        $this->actingAs($this->user)
            ->from(route('tags.show', $this->laravel))
            ->delete(route('posts.destroy', $post))
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 0);
        $this->filtered()->assertDontSee('消すポスト');
    }

    // ---- 認可 ----

    public function test_未ログインではログイン画面に飛ばされる(): void
    {
        $this->get(route('tags.show', $this->laravel))->assertRedirect(route('login'));
    }
}
