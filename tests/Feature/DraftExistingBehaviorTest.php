<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\Reply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftExistingBehaviorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->other = User::factory()->create(['name' => 'だいち']);
    }

    private function makePost(array $overrides = []): Post
    {
        // created_at は fillable ではないので、過去の日時で作るには unguarded が要る
        return Post::unguarded(fn () => Post::create(array_merge([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => 'タイトル',
            'content' => '本文',
        ], $overrides)));
    }

    public function test_状態を指定せずに作ったポストは公開になる(): void
    {
        $this->assertSame(Post::STATUS_PUBLISHED, $this->makePost()->fresh()->status);
    }

    public function test_タイムラインには公開ポストが新しい順に並び下書きは混ざらない(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->makePost(['title' => '古い公開', 'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)]);
        $this->makePost(['title' => '下書きの途中', 'status' => Post::STATUS_DRAFT]);
        $this->makePost(['title' => '新しい公開', 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSeeInOrder(['新しい公開', '古い公開'])
            ->assertDontSee('下書きの途中');
    }

    public function test_編集と削除は投稿者本人にだけ出る(): void
    {
        $mine = $this->makePost(['title' => '自分のポスト']);

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('href="'.route('posts.edit', $mine).'"', false)
            ->assertSee('action="'.route('posts.destroy', $mine).'"', false);

        $this->actingAs($this->other)
            ->get(route('posts.index'))
            ->assertDontSee('href="'.route('posts.edit', $mine).'"', false)
            ->assertDontSee('action="'.route('posts.destroy', $mine).'"', false);
    }

    public function test_公開ポストを削除するとそのリプライといいねも消える(): void
    {
        $published = $this->makePost();
        Reply::create(['post_id' => $published->id, 'user_id' => $this->other->id, 'content' => '返信']);
        Like::create(['post_id' => $published->id, 'user_id' => $this->other->id]);

        $this->actingAs($this->user)->delete(route('posts.destroy', $published))->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('replies', 0);
        $this->assertDatabaseCount('likes', 0);
    }

    public function test_公開ポストの返信といいねだけでは編集済みにならない(): void
    {
        $published = $this->makePost();

        $this->actingAs($this->other)->post(route('replies.store', $published), ['content' => '返信']);
        $this->actingAs($this->other)->post(route('likes.store', $published));

        $this->assertFalse($published->fresh()->isEdited());
        $this->actingAs($this->user)->get(route('posts.index'))->assertDontSee('編集済み');
    }

    public function test_公開ポストは詳細ページで返信といいねが使える(): void
    {
        $published = $this->makePost();

        $this->actingAs($this->other)
            ->get(route('posts.show', $published))
            ->assertOk()
            ->assertSee('action="'.route('replies.store', $published).'"', false);
    }

    public function test_下書きを作ると公開ポストの一覧と編集済みの表示は変わらない(): void
    {
        $this->makePost(['title' => '公開ポスト']);

        $this->actingAs($this->user)
            ->post(route('posts.store'), [
                'action' => 'draft', 'title' => '下書き', 'category_id' => $this->category->id, 'content' => '本文',
            ]);

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('公開ポスト')
            ->assertDontSee('編集済み');
    }
}
