<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\Reply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    private Post $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->other = User::factory()->create(['name' => 'だいち']);
        $this->draft = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '書きかけ',
            'content' => '書きかけの本文',
            'status' => Post::STATUS_DRAFT,
        ]);
    }

    private function reply(?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.index'))
            ->post(route('replies.store', $this->draft), ['content' => '返信です']);
    }

    // ---- 他人 ----

    public function test_他人の下書きの詳細ページは403になる(): void
    {
        $this->actingAs($this->other)->get(route('posts.show', $this->draft))->assertForbidden();
    }

    public function test_他人の下書きの編集画面は403になる(): void
    {
        $this->actingAs($this->other)->get(route('posts.edit', $this->draft))->assertForbidden();
    }

    public function test_他人の下書きに保存を送ると403になり下書きは変わらない(): void
    {
        $this->actingAs($this->other)
            ->put(route('posts.update', $this->draft), [
                'action' => 'draft', 'title' => '乗っ取り', 'category_id' => $this->category->id, 'content' => '本文',
            ])
            ->assertForbidden();

        $this->assertSame('書きかけ', $this->draft->fresh()->title);
    }

    public function test_他人の下書きに公開を送ると403になり下書きのまま変わらない(): void
    {
        $this->actingAs($this->other)
            ->put(route('posts.update', $this->draft), [
                'action' => 'publish', 'title' => '乗っ取り', 'category_id' => $this->category->id, 'content' => '本文',
            ])
            ->assertForbidden();

        $fresh = $this->draft->fresh();
        $this->assertSame(Post::STATUS_DRAFT, $fresh->status);
        $this->assertSame('書きかけ', $fresh->title);
    }

    public function test_他人の下書きに返信を送ると403になり返信は増えない(): void
    {
        $this->reply($this->other)->assertForbidden();

        $this->assertDatabaseCount('replies', 0);
    }

    public function test_他人の下書きにいいねを送ると403になり増えない(): void
    {
        $this->actingAs($this->other)->post(route('likes.store', $this->draft))->assertForbidden();

        $this->assertDatabaseCount('likes', 0);
    }

    public function test_他人の下書きのいいね取り消しを送ると403になりデータは変わらない(): void
    {
        $like = Like::create(['post_id' => $this->draft->id, 'user_id' => $this->other->id]);

        $this->actingAs($this->other)->delete(route('likes.destroy', $this->draft))->assertForbidden();

        $this->assertDatabaseHas('likes', ['id' => $like->id]);
    }

    // ---- 本人 ----

    public function test_自分の下書きにも返信を送ると403になり増えない(): void
    {
        $this->reply()->assertForbidden();

        $this->assertDatabaseCount('replies', 0);
    }

    public function test_自分の下書きにもいいねを送ると403になり増えない(): void
    {
        $this->actingAs($this->user)->post(route('likes.store', $this->draft))->assertForbidden();

        $this->assertDatabaseCount('likes', 0);
    }

    public function test_自分の下書きにもいいね取り消しを送ると403になる(): void
    {
        $this->actingAs($this->user)->delete(route('likes.destroy', $this->draft))->assertForbidden();
    }

    public function test_下書きへの返信は入力が空でも先に403になる(): void
    {
        // 認可を入力チェックより前に行うので、空の本文でも 422 や入力エラーでなく 403
        $this->actingAs($this->user)
            ->post(route('replies.store', $this->draft), ['content' => ''])
            ->assertForbidden();
    }

    // ---- 未ログイン ----

    public function test_未ログインでは下書きの保存と公開と削除がログイン画面に移りデータは変わらない(): void
    {
        $payload = ['title' => '乗っ取り', 'category_id' => $this->category->id, 'content' => '本文'];

        $this->put(route('posts.update', $this->draft), $payload + ['action' => 'draft'])->assertRedirect(route('login'));
        $this->put(route('posts.update', $this->draft), $payload + ['action' => 'publish'])->assertRedirect(route('login'));
        $this->delete(route('posts.destroy', $this->draft))->assertRedirect(route('login'));

        $fresh = $this->draft->fresh();
        $this->assertSame('書きかけ', $fresh->title);
        $this->assertSame(Post::STATUS_DRAFT, $fresh->status);
    }

    // ---- 公開ポストの返信といいね ----

    public function test_公開ポストへの返信といいねは今までどおり使えて編集済みにならない(): void
    {
        $published = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開',
            'content' => '公開の本文',
        ]);

        $this->actingAs($this->other)
            ->post(route('replies.store', $published), ['content' => '返信です'])
            ->assertRedirect(route('posts.show', $published));
        $this->actingAs($this->other)->post(route('likes.store', $published))->assertRedirect();

        $this->assertDatabaseCount('replies', 1);
        $this->assertDatabaseCount('likes', 1);
        $this->assertFalse($published->fresh()->isEdited());
        $this->assertInstanceOf(Reply::class, Reply::first());
    }

    public function test_他人の公開ポストの詳細ページは今までどおり見られる(): void
    {
        $published = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開タイトル',
            'content' => '公開の本文',
        ]);

        $this->actingAs($this->other)
            ->get(route('posts.show', $published))
            ->assertOk()
            ->assertSee('公開タイトル');
    }
}
